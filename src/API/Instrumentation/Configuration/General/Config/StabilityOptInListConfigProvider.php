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
 * Provides `instrumentation/development.general.stability_opt_in_list`. It is validated so that
 * a portable configuration file parses, and then discarded: nothing in this SDK reads it yet, so
 * the provider creates no configuration.
 *
 * The setting is a string, and a provider describes an array node. The string is therefore
 * wrapped in an array before it is validated.
 *
 * @internal
 * @implements ComponentProvider<?GeneralInstrumentationConfiguration>
 */
final class StabilityOptInListConfigProvider implements ComponentProvider
{
    #[\Override]
    public function createPlugin(array $properties, Context $context): ?GeneralInstrumentationConfiguration
    {
        return null;
    }

    #[\Override]
    public function getConfig(ComponentProviderRegistry $registry, NodeBuilder $builder): ArrayNodeDefinition
    {
        $node = $builder->arrayNode('stability_opt_in_list');
        $node
            ->beforeNormalization()->always(static fn (mixed $value): array => $value === null ? [] : ['value' => $value])->end()
            ->children()
                ->node('value', 'string')->defaultNull()->end()
            ->end()
        ;

        return $node;
    }
}
