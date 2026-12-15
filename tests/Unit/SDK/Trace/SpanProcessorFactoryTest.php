<?php

declare(strict_types=1);

namespace OpenTelemetry\Tests\Unit\SDK\Trace;

use OpenTelemetry\API\Behavior\Internal\Logging;
use OpenTelemetry\SDK\Common\Configuration\Defaults;
use OpenTelemetry\SDK\Common\Configuration\Variables;
use OpenTelemetry\SDK\Trace\SpanExporterInterface;
use OpenTelemetry\SDK\Trace\SpanProcessor\BatchSpanProcessor;
use OpenTelemetry\SDK\Trace\SpanProcessor\NoopSpanProcessor;
use OpenTelemetry\SDK\Trace\SpanProcessor\SimpleSpanProcessor;
use OpenTelemetry\SDK\Trace\SpanProcessorFactory;
use OpenTelemetry\Tests\TestState;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

#[CoversClass(SpanProcessorFactory::class)]
class SpanProcessorFactoryTest extends TestCase
{
    use TestState;

    /**
     * @psalm-suppress ArgumentTypeCoercion
     */
    #[DataProvider('processorProvider')]
    public function test_span_processor_factory_create_span_processor_from_environment(string $processorName, string $expected): void
    {
        $this->setEnvironmentVariable('OTEL_PHP_TRACES_PROCESSOR', $processorName);
        $factory = new SpanProcessorFactory();
        $this->assertInstanceOf($expected, $factory->create($this->createStub(SpanExporterInterface::class)));
    }

    public static function processorProvider(): array
    {
        return [
            'batch' => ['batch', BatchSpanProcessor::class],
            'simple' => ['simple', SimpleSpanProcessor::class],
            'noop' => ['noop', NoopSpanProcessor::class],
            'none' => ['none', NoopSpanProcessor::class],
        ];
    }

    public function test_span_processor_factory_default_span_processor(): void
    {
        $factory = new SpanProcessorFactory();
        $exporter = $this->createStub(SpanExporterInterface::class);
        $this->assertInstanceOf(BatchSpanProcessor::class, $factory->create($exporter));
    }

    /**
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.62.0/specification/configuration/common.md#numeric
     */
    public function test_span_processor_factory_ignores_out_of_range_batch_settings(): void
    {
        Logging::disable();
        $expected = [
            'maxQueueSize' => Defaults::OTEL_BSP_MAX_QUEUE_SIZE,
            'scheduledDelayNanos' => Defaults::OTEL_BSP_SCHEDULE_DELAY * 1_000_000,
            'maxExportBatchSize' => Defaults::OTEL_BSP_MAX_EXPORT_BATCH_SIZE,
        ];
        $this->setEnvironmentVariable(Variables::OTEL_BSP_MAX_QUEUE_SIZE, '0');
        $this->setEnvironmentVariable(Variables::OTEL_BSP_SCHEDULE_DELAY, '10000000000000');
        $this->setEnvironmentVariable(Variables::OTEL_BSP_EXPORT_TIMEOUT, '-1');
        $this->setEnvironmentVariable(Variables::OTEL_BSP_MAX_EXPORT_BATCH_SIZE, '0');

        $processor = (new SpanProcessorFactory())->create($this->createStub(SpanExporterInterface::class));
        $this->assertInstanceOf(BatchSpanProcessor::class, $processor);

        $reflection = new ReflectionClass($processor);
        foreach ($expected as $propertyName => $value) {
            $this->assertSame($value, $reflection->getProperty($propertyName)->getValue($processor));
        }
    }

    /**
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.62.0/specification/configuration/sdk-environment-variables.md#enum
     */
    public function test_span_processor_factory_unknown_span_processor_uses_default(): void
    {
        Logging::disable();
        $this->setEnvironmentVariable('OTEL_PHP_TRACES_PROCESSOR', 'foo');
        $factory = new SpanProcessorFactory();
        $exporter = $this->createStub(SpanExporterInterface::class);
        $this->assertInstanceOf(BatchSpanProcessor::class, $factory->create($exporter));
    }
}
