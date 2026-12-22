<?php

declare(strict_types=1);

namespace OpenTelemetry\Tests\Unit\Config\SDK\Configuration\Internal;

use ExampleSDK\ComponentProvider\OpenTelemetryConfiguration;
use ExampleSDK\ComponentProvider\Propagator\TextMapPropagatorBaggage;
use ExampleSDK\ComponentProvider\Trace\SamplerAlwaysOff;
use OpenTelemetry\API\Configuration\Config\ComponentProvider;
use OpenTelemetry\Config\SDK\Configuration\ConfigurationFactory;
use OpenTelemetry\Config\SDK\Configuration\Environment\EnvSourceReader;
use OpenTelemetry\Config\SDK\Configuration\Internal\ComponentProviderRegistry;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;

#[CoversClass(ComponentProviderRegistry::class)]
final class ComponentProviderRegistryTest extends TestCase
{
    public function test_unknown_provider_error_points_to_the_spi_plugin_without_providers(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageMatches('/unknown provider "always_on", available providers are none\. .*tbachert\/spi.*allow-plugins/');

        self::processAlwaysOnSampler([]);
    }

    public function test_unknown_provider_error_points_to_the_spi_plugin_when_only_other_components_have_providers(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageMatches('/unknown provider "always_on", available providers are none\. .*tbachert\/spi.*allow-plugins/');

        self::processAlwaysOnSampler([new TextMapPropagatorBaggage()]);
    }

    public function test_unknown_provider_error_has_no_plugin_hint_when_the_component_has_providers(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageMatches('/unknown provider "always_on", available providers are "always_off"$/');

        self::processAlwaysOnSampler([new SamplerAlwaysOff()]);
    }

    /**
     * @param list<ComponentProvider> $componentProviders
     */
    private static function processAlwaysOnSampler(array $componentProviders): void
    {
        $factory = new ConfigurationFactory($componentProviders, new OpenTelemetryConfiguration(), new EnvSourceReader([]));
        $factory->process([[
            'file_format' => '0.1',
            'tracer_provider' => [
                'sampler' => [
                    'always_on' => null,
                ],
            ],
        ]]);
    }
}
