<?php

declare(strict_types=1);

namespace OpenTelemetry\API\Instrumentation\Configuration\General\Config;

use OpenTelemetry\API\Configuration\Config\ComponentProvider;
use OpenTelemetry\API\Configuration\Config\ComponentProviderRegistry;
use OpenTelemetry\API\Configuration\Context;
use OpenTelemetry\API\Instrumentation\AutoInstrumentation\GeneralInstrumentationConfiguration;
use Symfony\Component\Config\Definition\Builder\ArrayNodeDefinition;
use Symfony\Component\Config\Definition\Builder\NodeBuilder;

/**
 * A section of `instrumentation/development.general` that holds only a `semconv` node, such as
 * `db`. It is validated so that a portable configuration file parses, and then discarded: nothing
 * in this SDK reads it yet, so the provider creates no configuration.
 *
 * @internal
 * @implements ComponentProvider<?GeneralInstrumentationConfiguration>
 */
abstract class SemconvOnlyConfigProvider implements ComponentProvider
{
    /**
     * The key of the section under `general`.
     */
    abstract protected function name(): string;

    #[\Override]
    final public function createPlugin(array $properties, Context $context): ?GeneralInstrumentationConfiguration
    {
        return null;
    }

    #[\Override]
    final public function getConfig(ComponentProviderRegistry $registry, NodeBuilder $builder): ArrayNodeDefinition
    {
        $node = $builder->arrayNode($this->name());
        $node
            ->ignoreExtraKeys()
            ->children()
                ->append(SemconvConfig::node($builder))
            ->end()
        ;

        return $node;
    }
}
