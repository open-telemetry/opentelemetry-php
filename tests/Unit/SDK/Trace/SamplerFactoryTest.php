<?php

declare(strict_types=1);

namespace OpenTelemetry\Tests\Unit\SDK\Trace;

use OpenTelemetry\API\Behavior\Internal\Logging;
use OpenTelemetry\API\Behavior\Internal\LogWriter\LogWriterInterface;
use OpenTelemetry\SDK\Trace\Sampler\AlwaysOnSampler;
use OpenTelemetry\SDK\Trace\Sampler\ParentBased;
use OpenTelemetry\SDK\Trace\SamplerFactory;
use OpenTelemetry\Tests\TestState;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LogLevel;

#[CoversClass(SamplerFactory::class)]
class SamplerFactoryTest extends TestCase
{
    use TestState;

    /**
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.62.0/specification/configuration/sdk-environment-variables.md#enum
     */
    #[DataProvider('samplerProvider')]
    public function test_create_sampler_from_environment(string $samplerName, string $expected, ?string $arg = null): void
    {
        $this->setEnvironmentVariable('OTEL_TRACES_SAMPLER', $samplerName);
        $this->setEnvironmentVariable('OTEL_TRACES_SAMPLER_ARG', $arg);
        $factory = new SamplerFactory();
        $sampler = $factory->create();
        $this->assertStringContainsString($expected, $sampler->getDescription());
    }

    public static function samplerProvider(): array
    {
        return [
            'default sampler' => ['', 'ParentBased+AlwaysOn'],
            'always on' => ['always_on', 'AlwaysOn'],
            'mixed case always on' => ['Always_On', 'AlwaysOn'],
            'mixed case parent based trace id ratio' => ['ParentBased_TraceIdRatio', 'ParentBased+TraceIdRatio', '0.95'],
            'always off' => ['always_off', 'AlwaysOff'],
            'trace id ratio' => ['traceidratio', 'TraceIdRatio', '0.95'],
            'parent based always on' => ['parentbased_always_on', 'ParentBased+AlwaysOn'],
            'parent based always off' => ['parentbased_always_off', 'ParentBased+AlwaysOff'],
            'parent based trade id ratio' => ['parentbased_traceidratio', 'ParentBased+TraceIdRatio', '0.95'],
        ];
    }

    /**
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.62.0/specification/configuration/sdk-environment-variables.md#enum
     */
    #[DataProvider('unusableSamplerProvider')]
    public function test_unusable_sampler_uses_default(string $samplerName): void
    {
        $this->setEnvironmentVariable('OTEL_TRACES_SAMPLER', $samplerName);
        $logWriter = $this->createMock(LogWriterInterface::class);
        $logWriter->expects($this->once())
            ->method('write')
            ->with(LogLevel::WARNING, $this->stringContains($samplerName), $this->anything());
        Logging::setLogWriter($logWriter);

        $sampler = (new SamplerFactory())->create();

        $this->assertSame((new ParentBased(new AlwaysOnSampler()))->getDescription(), $sampler->getDescription());
    }

    public static function unusableSamplerProvider(): array
    {
        return [
            'unknown' => ['not-a-sampler'],
            'known but not supported' => ['xray'],
        ];
    }

    /**
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.62.0/specification/configuration/sdk-environment-variables.md#general-sdk-configuration
     */
    #[DataProvider('ratioWithoutValidArgProvider')]
    public function test_ratio_sampler_defaults_to_one_without_a_valid_arg(string $samplerName, string $expected, ?string $arg): void
    {
        $this->setEnvironmentVariable('OTEL_TRACES_SAMPLER', $samplerName);
        $this->setEnvironmentVariable('OTEL_TRACES_SAMPLER_ARG', $arg);

        $this->assertSame($expected, (new SamplerFactory())->create()->getDescription());
    }

    public static function ratioWithoutValidArgProvider(): array
    {
        return [
            'ratio without arg' => ['traceidratio', 'TraceIdRatioBased{1.000000}', null],
            'parent ratio without arg' => ['parentbased_traceidratio', 'ParentBased+TraceIdRatioBased{1.000000}', null],
            'ratio with invalid arg' => ['traceidratio', 'TraceIdRatioBased{1.000000}', 'foo'],
            'parent ratio with invalid arg' => ['parentbased_traceidratio', 'ParentBased+TraceIdRatioBased{1.000000}', 'foo'],
            'ratio with out of range arg' => ['traceidratio', 'TraceIdRatioBased{1.000000}', '2'],
        ];
    }
}
