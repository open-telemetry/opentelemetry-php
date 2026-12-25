<?php

declare(strict_types=1);

namespace OpenTelemetry\Config\SDK\Configuration\Internal;

use function array_key_first;
use function array_keys;
use function array_map;
use function count;
use function implode;
use InvalidArgumentException;
use function is_string;
use LogicException;
use OpenTelemetry\API\Configuration\Config\ComponentProvider;
use OpenTelemetry\Config\SDK\Configuration\IgnoresUnknownProviders;
use OpenTelemetry\Config\SDK\Configuration\ResourceCollection;
use OpenTelemetry\Config\SDK\Configuration\Validation;
use Psr\Log\LogLevel;
use ReflectionClass;
use ReflectionIntersectionType;
use ReflectionNamedType;
use ReflectionType;
use ReflectionUnionType;
use function sprintf;
use Symfony\Component\Config\Definition\BaseNode;
use Symfony\Component\Config\Definition\Builder\ArrayNodeDefinition;
use Symfony\Component\Config\Definition\Builder\NodeBuilder;
use Symfony\Component\Config\Definition\Builder\NodeDefinition;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\NodeInterface;
use Symfony\Component\Config\Definition\Processor;

/**
 * @internal
 */
final class ComponentProviderRegistry implements \OpenTelemetry\API\Configuration\Config\ComponentProviderRegistry, ResourceTrackable
{
    /** @var iterable<Normalization> */
    private readonly iterable $normalizations;
    private readonly NodeBuilder $builder;
    /** @var array<string, array<string, ComponentProviderRegistryEntry>> */
    private array $providers = [];
    private ?ResourceCollection $resources = null;

    /**
     * @param iterable<Normalization> $normalizations
     */
    public function __construct(iterable $normalizations, NodeBuilder $builder, private readonly UnknownKeys $unknownKeys)
    {
        $this->normalizations = $normalizations;
        $this->builder = $builder;
    }

    public function register(ComponentProvider $provider): void
    {
        $config = $provider->getConfig($this, $this->builder);

        $name = self::loadName($config);
        $type = self::loadType($provider);
        if (isset($this->providers[$type][$name])) {
            throw new LogicException(sprintf('Duplicate component provider registered for "%s" "%s"', $type, $name));
        }

        $this->providers[$type][$name] = new ComponentProviderRegistryEntry($provider, $config);
    }

    #[\Override]
    public function trackResources(?ResourceCollection $resources): void
    {
        $this->resources = $resources;
    }

    #[\Override]
    public function component(string $name, string $type): NodeDefinition
    {
        $node = $this->builder->arrayNode($name);
        $this->applyToArrayNode($node, $name, $type);

        return $node;
    }

    #[\Override]
    public function componentList(string $name, string $type): ArrayNodeDefinition
    {
        $node = $this->builder->arrayNode($name)->defaultValue([]);
        // Guaranteed by the node class {@see ConfigurationFactory} registers for `array`.
        \assert($node instanceof IgnoresUnknownProviders);
        $this->applyToArrayNode($node->arrayPrototype(), $name, $type, $node);

        return $node;
    }

    #[\Override]
    public function componentMap(string $name, string $type): ArrayNodeDefinition
    {
        $node = $this->builder->arrayNode($name);
        // Guaranteed by the node class {@see ConfigurationFactory} registers for `array`.
        \assert($node instanceof IgnoresUnknownProviders);
        $node->info(sprintf('Component "%s"', $type));
        $node->performNoDeepMerging();
        $node->ignoreExtraKeys(false);
        // `$node` is read back at finalization rather than now, because the caller opts in via
        // IgnoresUnknownProviders::ATTRIBUTE after this method has returned.
        $node->validate()->always(function (array|null $value) use ($node, $name, $type): array {
            $ignoreUnknown = $node->ignoresUnknownProviders();
            $components = [];
            foreach ($value ?? [] as $key => $config) {
                self::ensureProviderName($key, $type);
                $components[] = $ignoreUnknown && !isset($this->providers[$type][$key])
                    ? $this->skip($name, (string) $key, $type, self::unknownProviderLogLevel($node))
                    : $this->process($type, $key, [$key => $config], self::pathOf($node));
            }

            return $components;
        });

        return $node;
    }

    #[\Override]
    public function componentNames(string $name, string $type): ArrayNodeDefinition
    {
        $node = $this->builder->arrayNode($name);
        $node->scalarPrototype()->validate()->always(Validation::ensureString())->end()->end();
        $node->validate()->always(function (array $value) use ($node, $type): array {
            $plugins = [];
            foreach ($value as $name) {
                $plugins[] = $this->process($type, $name, [], self::pathOf($node));
            }

            return $plugins;
        });

        return $node;
    }

    /**
     * @param ?IgnoresUnknownProviders $optIn node to read the unknown-provider opt-in from at
     *        finalization, when the caller has had a chance to set the attribute; the prototype
     *        itself cannot carry it, as callers only see the enclosing list node
     */
    private function applyToArrayNode(ArrayNodeDefinition $node, string $name, string $type, ?IgnoresUnknownProviders $optIn = null): void
    {
        $node->info(sprintf('Component "%s"', $type));
        $node->performNoDeepMerging();
        $node->ignoreExtraKeys(false);
        // Null reaches here only for an optional component, which then takes its default.
        $node->validate()->always(function (?array $value) use ($node, $name, $type, $optIn): ?\OpenTelemetry\API\Configuration\Config\ComponentPlugin {
            if ($value === null) {
                return null;
            }
            if (count($value) !== 1) {
                throw new InvalidArgumentException(sprintf(
                    'Component "%s" must have exactly one provider defined, got %s',
                    $type,
                    implode(', ', array_map(json_encode(...), array_keys($value)) ?: ['none'])
                ));
            }

            $key = array_key_first($value);
            self::ensureProviderName($key, $type);
            if ($optIn?->ignoresUnknownProviders() && !isset($this->providers[$type][$key])) {
                return $this->skip($name, (string) $key, $type);
            }

            return $this->process($type, $key, $value, self::pathOf($node));
        });
    }

    private static function pathOf(ArrayNodeDefinition $node): string
    {
        return self::builtNodeOf($node)->getPath();
    }

    private static function builtNodeOf(ArrayNodeDefinition $node): NodeInterface
    {
        // Guaranteed by the node class {@see ConfigurationFactory} registers for `array`.
        \assert($node instanceof \OpenTelemetry\Config\SDK\Configuration\Internal\NodeDefinition\ArrayNodeDefinition);
        $built = $node->builtNode();
        \assert($built !== null);

        return $built;
    }

    /**
     * A list where a map is expected has integer keys.
     *
     * @psalm-assert string $key
     */
    private static function ensureProviderName(int|string $key, string $type): void
    {
        if (!is_string($key)) {
            throw new InvalidArgumentException(sprintf(
                'Component "%s" must be keyed by provider name, got %d',
                $type,
                $key,
            ));
        }
    }

    private function skip(string $name, string $key, string $type, string $logLevel = LogLevel::WARNING): SkippedComponentPlugin
    {
        return new SkippedComponentPlugin($name, $key, array_keys($this->providers[$type] ?? []), $logLevel);
    }

    private static function unknownProviderLogLevel(ArrayNodeDefinition $node): string
    {
        $built = self::builtNodeOf($node);

        return $built instanceof BaseNode
            ? $built->getAttribute(IgnoresUnknownProviders::LOG_LEVEL_ATTRIBUTE, LogLevel::WARNING)
            : LogLevel::WARNING;
    }

    /**
     * @param string $path path of the node holding the component
     */
    private function process(string $type, string $name, mixed $configs, string $path): ComponentPlugin
    {
        if (!$provider = $this->providers[$type][$name] ?? null) {
            throw new InvalidArgumentException(sprintf(
                'Component "%s" uses unknown provider "%s", available providers are %s',
                $type,
                $name,
                implode(', ', array_map(json_encode(...), array_keys($this->providers[$type] ?? [])) ?: ['none'])
            ));
        }

        if (!$provider->node instanceof NodeInterface) {
            $provider->node = $provider->node->getNode(forceRootNode: true);
            if ($provider->node instanceof NormalizationsAware) {
                $provider->node->setNormalizations($this->normalizations);
            }
            $this->unknownKeys->attachTo($provider->node);
        }

        $node = $provider->node;

        try {
            $componentConfig = $this->unknownKeys->within($path, static fn (): array => (new Processor())->process($node, $configs));
        } catch (InvalidConfigurationException $e) {
            throw new InvalidArgumentException($e->getMessage(), $e->getCode(), $e);
        }

        $this->resources?->addClassResource($provider);

        return new ComponentPlugin($componentConfig, $provider->componentProvider);
    }

    /**
     * @psalm-suppress PossiblyNullFunctionCall,InaccessibleProperty
     */
    private static function loadName(NodeDefinition $node): string
    {
        static $accessor;
        // @phpstan-ignore-next-line
        $accessor ??= (static fn (NodeDefinition $node): ?string => $node->name)->bindTo(null, NodeDefinition::class);

        return $accessor($node);
    }

    private static function loadType(ComponentProvider $provider): string
    {
        /** @noinspection PhpUnhandledExceptionInspection */
        if ($returnType = (new ReflectionClass($provider))->getMethod('createPlugin')->getReturnType()) {
            return self::typeToString($returnType);
        }

        return 'mixed';
    }

    private static function typeToString(ReflectionType $type): string
    {
        /** @phpstan-ignore-next-line */
        return match ($type::class) {
            ReflectionNamedType::class => $type->getName(),
            ReflectionUnionType::class => implode('|', array_map(self::typeToString(...), $type->getTypes())),
            ReflectionIntersectionType::class => implode('&', array_map(self::typeToString(...), $type->getTypes())),
        };
    }
}
