<?php

declare(strict_types=1);

namespace OpenTelemetry\Tests\Unit\SDK\Common\Configuration;

use OpenTelemetry\API\Behavior\Internal\Logging;
use OpenTelemetry\API\Behavior\Internal\LogWriter\LogWriterInterface;
use OpenTelemetry\SDK\Common\Configuration\EnvResolver;
use OpenTelemetry\SDK\Common\Configuration\Variables;
use OpenTelemetry\Tests\TestState;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LogLevel;

#[CoversClass(EnvResolver::class)]
class EnvResolverTest extends TestCase
{
    use TestState;

    public function test_int(): void
    {
        $this->setEnvironmentVariable('OTEL_FOO', '42');

        $this->assertSame(42, (new EnvResolver())->int('OTEL_FOO'));
    }

    /**
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.62.0/specification/configuration/sdk-environment-variables.md#numeric
     */
    public function test_invalid_int_is_treated_as_unset(): void
    {
        $this->expectWarning('Invalid integer value "foo" for OTEL_FOO');
        $this->setEnvironmentVariable('OTEL_FOO', 'foo');

        $this->assertNull((new EnvResolver())->int('OTEL_FOO'));
    }

    /**
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.62.0/specification/configuration/sdk-environment-variables.md#numeric
     */
    public function test_invalid_int_with_library_default_is_treated_as_unset(): void
    {
        $this->expectWarning('Invalid integer value "abc" for OTEL_BSP_MAX_QUEUE_SIZE');
        $this->setEnvironmentVariable(Variables::OTEL_BSP_MAX_QUEUE_SIZE, 'abc');

        $this->assertNull((new EnvResolver())->int(Variables::OTEL_BSP_MAX_QUEUE_SIZE));
    }

    /**
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.62.0/specification/configuration/common.md#numeric
     */
    public function test_int_out_of_range_is_treated_as_unset(): void
    {
        $this->expectWarning('Out of range value "-1" for OTEL_FOO');
        $this->setEnvironmentVariable('OTEL_FOO', '-1');

        $this->assertNull((new EnvResolver())->int('OTEL_FOO'));
    }

    /**
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.62.0/specification/configuration/common.md#numeric
     */
    public function test_numeric_out_of_range_is_treated_as_unset(): void
    {
        $this->expectWarning('Out of range value "1.5" for OTEL_FOO');
        $this->setEnvironmentVariable('OTEL_FOO', '1.5');

        $this->assertNull((new EnvResolver())->numeric('OTEL_FOO', 0, 1));
    }

    public function test_int_without_bounds(): void
    {
        $this->setEnvironmentVariable('OTEL_FOO', '-5');

        $this->assertSame(-5, (new EnvResolver())->int('OTEL_FOO', null, null));
    }

    public function test_int_bounds_can_widen_library_range(): void
    {
        $this->setEnvironmentVariable(Variables::OTEL_EXPORTER_OTLP_TIMEOUT, '3000000000');
        $this->setEnvironmentVariable(Variables::OTEL_BSP_SCHEDULE_DELAY, '-1');
        $this->setEnvironmentVariable(Variables::OTEL_BSP_MAX_QUEUE_SIZE, '0');

        $resolver = new EnvResolver();
        $this->assertSame(3000000000, $resolver->int(Variables::OTEL_EXPORTER_OTLP_TIMEOUT, max: null));
        $this->assertSame(-1, $resolver->int(Variables::OTEL_BSP_SCHEDULE_DELAY, min: null));
        $this->assertSame(0, $resolver->int(Variables::OTEL_BSP_MAX_QUEUE_SIZE));
    }

    public function test_numeric_bounds_can_widen_library_range(): void
    {
        $this->setEnvironmentVariable(Variables::OTEL_EXPORTER_OTLP_TIMEOUT, '3000000000');

        $this->assertSame(3000000000, (new EnvResolver())->numeric(Variables::OTEL_EXPORTER_OTLP_TIMEOUT, max: null));
    }

    public function test_numeric(): void
    {
        $this->setEnvironmentVariable('OTEL_FOO', '1.5');

        $this->assertSame(1.5, (new EnvResolver())->numeric('OTEL_FOO'));
    }

    public function test_numeric_accepts_integer_variable(): void
    {
        $this->setEnvironmentVariable(Variables::OTEL_BSP_SCHEDULE_DELAY, '5000');

        $this->assertSame(5000, (new EnvResolver())->numeric(Variables::OTEL_BSP_SCHEDULE_DELAY));
    }

    /**
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.62.0/specification/configuration/sdk-environment-variables.md#numeric
     */
    public function test_invalid_numeric_is_treated_as_unset(): void
    {
        $this->expectWarning('Invalid float value "foo" for OTEL_FOO');
        $this->setEnvironmentVariable('OTEL_FOO', 'foo');

        $this->assertNull((new EnvResolver())->numeric('OTEL_FOO'));
    }

    /**
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.62.0/specification/configuration/sdk-environment-variables.md#enum
     */
    public function test_unknown_enum_is_treated_as_unset(): void
    {
        $logWriter = $this->createMock(LogWriterInterface::class);
        $logWriter->expects($this->never())->method('write');
        Logging::setLogWriter($logWriter);
        $this->setEnvironmentVariable(Variables::OTEL_TRACES_SAMPLER, 'not-a-sampler');

        $this->assertNull((new EnvResolver())->enum(Variables::OTEL_TRACES_SAMPLER, ['always_off', 'parentbased_always_on']));
    }

    public function test_enum_is_lowercased(): void
    {
        $this->setEnvironmentVariable(Variables::OTEL_TRACES_SAMPLER, 'ALWAYS_OFF');

        $this->assertSame('always_off', (new EnvResolver())->enum(Variables::OTEL_TRACES_SAMPLER, ['always_off']));
    }

    public function test_unknown_enum_falls_through_to_next_source(): void
    {
        $this->setEnvironmentVariable(Variables::OTEL_TRACES_SAMPLER, 'not-a-sampler');
        $this->addConfigurationSource(Variables::OTEL_TRACES_SAMPLER, 'ALWAYS_OFF');

        $this->assertSame('always_off', (new EnvResolver())->enum(Variables::OTEL_TRACES_SAMPLER, ['always_off', 'parentbased_always_on']));
    }

    public function test_unknown_enum_in_every_source_is_treated_as_unset(): void
    {
        $this->setEnvironmentVariable(Variables::OTEL_TRACES_SAMPLER, 'not-a-sampler');
        $this->addConfigurationSource(Variables::OTEL_TRACES_SAMPLER, 'also-not-a-sampler');

        $this->assertNull((new EnvResolver())->enum(Variables::OTEL_TRACES_SAMPLER, ['always_off', 'parentbased_always_on']));
    }

    private function expectWarning(string $message): void
    {
        $logWriter = $this->createMock(LogWriterInterface::class);
        $logWriter->expects($this->once())
            ->method('write')
            ->with(LogLevel::WARNING, $this->stringContains($message), $this->anything());
        Logging::setLogWriter($logWriter);
    }
}
