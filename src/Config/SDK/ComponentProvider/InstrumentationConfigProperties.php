<?php

declare(strict_types=1);

namespace OpenTelemetry\Config\SDK\ComponentProvider;

use function is_array;
use OpenTelemetry\API\Configuration\ArrayConfigProperties;
use OpenTelemetry\API\Configuration\Config\ComponentProvider;
use OpenTelemetry\API\Configuration\Config\ComponentProviderRegistry;
use OpenTelemetry\API\Configuration\Context;
use Symfony\Component\Config\Definition\Builder\ArrayNodeDefinition;
use Symfony\Component\Config\Definition\Builder\NodeBuilder;

/**
 * Root for the `instrumentation/development` node as written, with no schema below `php` and
 * `general`. {@see InstrumentationConfigurationRegistry} is the root for the typed configuration.
 *
 * Other languages' nodes are left out, because a language may add its own substitution prefixes,
 * such as Java's `${sys:...}`, and substitution fails on a prefix it doesn't know.
 *
 * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.61.0/specification/configuration/api.md#get-instrumentation-config
 *
 * @internal
 * @implements ComponentProvider<ArrayConfigProperties>
 */
final class InstrumentationConfigProperties implements ComponentProvider
{
    /**
     * @param array{"instrumentation/development"?: array|null} $properties
     */
    #[\Override]
    public function createPlugin(array $properties, Context $context): ArrayConfigProperties
    {
        return new ArrayConfigProperties($properties['instrumentation/development'] ?? [], $context->logger);
    }

    #[\Override]
    public function getConfig(ComponentProviderRegistry $registry, NodeBuilder $builder): ArrayNodeDefinition
    {
        $node = $builder->arrayNode('instrumentation/development');
        $node
            ->ignoreExtraKeys()
            // The typed root rejects these, which logs the warning.
            ->beforeNormalization()
                ->ifTrue(static fn (mixed $value): bool => !is_array($value))
                ->then(static fn (): array => [])
            ->end()
            ->children()
                ->append($builder->node('php', 'untyped'))
                ->append($builder->node('general', 'untyped'))
            ->end()
        ;

        $root = $builder->arrayNode('open_telemetry');
        $root
            ->ignoreExtraKeys()
            ->children()
                ->append($node)
            ->end()
        ;

        return $root;
    }
}
