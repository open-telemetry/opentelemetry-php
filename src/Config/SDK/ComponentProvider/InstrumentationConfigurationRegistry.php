<?php

declare(strict_types=1);

namespace OpenTelemetry\Config\SDK\ComponentProvider;

use function array_is_list;
use function is_array;
use OpenTelemetry\API\Configuration\ArrayConfigProperties;
use OpenTelemetry\API\Configuration\Config\ComponentPlugin;
use OpenTelemetry\API\Configuration\Config\ComponentProvider;
use OpenTelemetry\API\Configuration\Config\ComponentProviderRegistry;
use OpenTelemetry\API\Configuration\Context;
use OpenTelemetry\API\Configuration\Noop\NoopConfigProperties;
use OpenTelemetry\API\Instrumentation\AutoInstrumentation\ConfigurationRegistry;
use OpenTelemetry\API\Instrumentation\AutoInstrumentation\InstrumentationConfiguration;
use OpenTelemetry\API\Instrumentation\Configuration\General\Config\HttpConfigProvider;
use OpenTelemetry\API\Instrumentation\Configuration\General\Config\SanitizationConfigProvider;
use OpenTelemetry\API\Instrumentation\Configuration\General\Config\SemconvConfig;
use OpenTelemetry\API\Instrumentation\Configuration\General\HttpConfig;
use OpenTelemetry\API\Instrumentation\Configuration\General\SanitizationConfig;
use OpenTelemetry\Config\SDK\Configuration\IgnoresUnknownProviders;
use OpenTelemetry\Config\SDK\Configuration\Validation;
use Psr\Log\LogLevel;
use function sprintf;
use Symfony\Component\Config\Definition\Builder\ArrayNodeDefinition;
use Symfony\Component\Config\Definition\Builder\NodeBuilder;

/**
 * Root for the `instrumentation/development` node, processed separately from {@see OpenTelemetrySdk}
 * even though both describe the same document.
 *
 * The separation means a node that does not validate costs the instrumentation config and
 * nothing else, leaving the SDK configured. `/development` is exempt from the file format's
 * versioning guarantees, so this node is the part of the document most likely to disagree with
 * what we can parse. Appended to the SDK root, one bad header list would be fatal to tracing.
 * `ignoreExtraKeys()` and {@see IgnoresUnknownProviders} tolerate unknown keys and unregistered
 * providers, not a known node that fails type validation.
 *
 * The reverse does not hold. {@see \OpenTelemetry\Config\SDK\Configuration::parseFile()} processes
 * the SDK root first, so an invalid SDK root costs both.
 *
 * @internal
 * @todo Append `instrumentation/development` to {@see OpenTelemetrySdk} and remove this provider
 *       once the node drops its `/development` suffix and joins the versioned schema. Merging
 *       sooner without losing the independent failure needs a variable node that runs this schema
 *       through a nested processor in its validation closure, as
 *       {@see \OpenTelemetry\Config\SDK\Configuration\Internal\ComponentProviderRegistry::process()}
 *       does. That trades a declared schema for a hand-rolled closure to save one tree walk.
 * @implements ComponentProvider<ConfigurationRegistry>
 */
class InstrumentationConfigurationRegistry implements ComponentProvider
{
    /**
     * @param array{
     *     "instrumentation/development"?: array{
     *         php?: array<string, ComponentPlugin<?InstrumentationConfiguration>>,
     *         general?: array{
     *             http?: array,
     *             sanitization?: array{url?: array{sensitive_query_parameters?: list<string>|null}},
     *         }
     *     }
     * } $properties
     */
    #[\Override]
    public function createPlugin(array $properties, Context $context): ConfigurationRegistry
    {
        $instrumentation = $properties['instrumentation/development'] ?? [];

        $general = [];
        if (($http = $instrumentation['general']['http'] ?? null) !== null) {
            $general[] = new HttpConfig($http);
        }
        if (($sanitization = $instrumentation['general']['sanitization'] ?? null) !== null) {
            $general[] = new SanitizationConfig($sanitization);
        }

        $configurationRegistry = new ConfigurationRegistry($context->getExtension(ArrayConfigProperties::class) ?? new NoopConfigProperties());
        foreach ($general as $configuration) {
            $configurationRegistry->add($configuration);
            $context = $context->withExtension($configuration);
        }
        foreach ($instrumentation['php'] ?? [] as $plugin) {
            if (($configuration = $plugin->create($context)) !== null) {
                $configurationRegistry->add($configuration);
            }
        }

        return $configurationRegistry;
    }

    #[\Override]
    public function getConfig(ComponentProviderRegistry $registry, NodeBuilder $builder): ArrayNodeDefinition
    {
        $root = $builder->arrayNode('open_telemetry');
        $root
            ->ignoreExtraKeys()
            ->children()
                ->append($this->getInstrumentationNodeConfig($registry, $builder))
            ->end()
        ;

        return $root;
    }

    private function getInstrumentationNodeConfig(ComponentProviderRegistry $registry, NodeBuilder $builder): ArrayNodeDefinition
    {
        $node = $builder->arrayNode('instrumentation/development');
        $node
            // Unknown keys are dropped rather than rejected throughout this node: the other
            // languages' keys are siblings of `php`, and `/development` is exempt from upstream's
            // versioning guarantees, so a key added in a minor release must not take the SDK down.
            // ignoreExtraKeys() only covers direct children, so every nested array node declared
            // under here has to repeat it for that to hold at depth.
            ->ignoreExtraKeys()
            // An instrumentation without a provider reads its node through ConfigProperties, so an
            // entry without one is expected.
            ->append($registry->componentMap('php', InstrumentationConfiguration::class)
                ->attribute(IgnoresUnknownProviders::ATTRIBUTE, true)
                ->attribute(IgnoresUnknownProviders::LOG_LEVEL_ATTRIBUTE, LogLevel::DEBUG))
            ->append($this->getGeneralConfig($registry, $builder))
        ;
        /** @psalm-suppress InvalidArgument */
        self::rejectIgnoredValues($node, 'instrumentation/development');

        return $node;
    }

    /**
     * Rejects two values that would be dropped without a word: `true`, which an array node takes as
     * empty, and a list in place of a mapping, whose items are all extra keys.
     */
    private static function rejectIgnoredValues(ArrayNodeDefinition $node, string $path): void
    {
        $node->treatTrueLike(true);

        $children = $node->getChildNodeDefinitions();
        // The prototype of a list or map, which has no name.
        unset($children['']);
        if ($children === []) {
            return;
        }

        $node
            ->beforeNormalization()
                ->ifTrue(static fn (mixed $value): bool => is_array($value) && $value !== [] && array_is_list($value))
                ->thenInvalid(sprintf('Expected "%s" to be a mapping, but got a list.', $path))
            ->end()
        ;
        foreach ($children as $name => $child) {
            /** @psalm-suppress TypeDoesNotContainType */
            if ($child instanceof ArrayNodeDefinition) {
                self::rejectIgnoredValues($child, $path . '.' . $name);
            }
        }
    }

    /**
     * `ExperimentalGeneralInstrumentation`: fixed properties, not a component map, because a scalar
     * sibling such as `stability_opt_in_list` cannot resolve to a provider. Everything but `http`
     * and `sanitization` is validated and discarded, since nothing in this SDK reads it yet.
     */
    private function getGeneralConfig(ComponentProviderRegistry $registry, NodeBuilder $builder): ArrayNodeDefinition
    {
        $node = $builder->arrayNode('general');
        $node
            ->ignoreExtraKeys()
            ->children()
                ->append((new HttpConfigProvider())->getConfig($registry, $builder))
                ->append($this->getSemconvOnlyConfig('code', $builder))
                ->append($this->getSemconvOnlyConfig('db', $builder))
                ->append($this->getSemconvOnlyConfig('gen_ai', $builder))
                ->append($this->getSemconvOnlyConfig('messaging', $builder))
                ->append($this->getSemconvOnlyConfig('rpc', $builder))
                ->append((new SanitizationConfigProvider())->getConfig($registry, $builder))
                ->scalarNode('stability_opt_in_list')
                    ->defaultNull()
                    ->validate()->always(Validation::ensureString())->end()
                ->end()
            ->end()
        ;

        return $node;
    }

    private function getSemconvOnlyConfig(string $name, NodeBuilder $builder): ArrayNodeDefinition
    {
        $node = $builder->arrayNode($name);
        $node
            ->ignoreExtraKeys()
            ->children()
                ->append(SemconvConfig::node($builder))
            ->end()
        ;

        return $node;
    }
}
