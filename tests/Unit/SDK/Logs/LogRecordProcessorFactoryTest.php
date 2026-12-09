<?php

declare(strict_types=1);

namespace OpenTelemetry\Tests\Unit\SDK\Logs;

use OpenTelemetry\API\Behavior\Internal\Logging;
use OpenTelemetry\SDK\Common\Configuration\Defaults;
use OpenTelemetry\SDK\Common\Configuration\Variables;
use OpenTelemetry\SDK\Logs\LogRecordExporterInterface;
use OpenTelemetry\SDK\Logs\LogRecordProcessorFactory;
use OpenTelemetry\SDK\Logs\Processor\BatchLogRecordProcessor;
use OpenTelemetry\SDK\Logs\Processor\MultiLogRecordProcessor;
use OpenTelemetry\SDK\Logs\Processor\NoopLogRecordProcessor;
use OpenTelemetry\SDK\Logs\Processor\SimpleLogRecordProcessor;
use OpenTelemetry\Tests\TestState;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

#[CoversClass(LogRecordProcessorFactory::class)]
class LogRecordProcessorFactoryTest extends TestCase
{
    use TestState;

    /**
     * @param class-string $expected
     */
    #[DataProvider('exporterProvider')]
    public function test_create(string $name, string $expected): void
    {
        $exporter = $this->createStub(LogRecordExporterInterface::class);
        $this->setEnvironmentVariable('OTEL_PHP_LOGS_PROCESSOR', $name);
        $processor = (new LogRecordProcessorFactory())->create($exporter);

        $this->assertInstanceOf($expected, $processor);
    }

    public static function exporterProvider(): array
    {
        return [
            ['batch', BatchLogRecordProcessor::class],
            ['simple', SimpleLogRecordProcessor::class],
            ['noop', NoopLogRecordProcessor::class],
            ['none', NoopLogRecordProcessor::class],
        ];
    }

    public function test_create_invalid(): void
    {
        $this->setEnvironmentVariable('OTEL_PHP_LOGS_PROCESSOR', 'baz');
        $this->expectException(\InvalidArgumentException::class);

        (new LogRecordProcessorFactory())->create($this->createStub(LogRecordExporterInterface::class));
    }

    public function test_create_multiple(): void
    {
        $this->setEnvironmentVariable('OTEL_PHP_LOGS_PROCESSOR', 'batch,simple');
        $processor = (new LogRecordProcessorFactory())->create($this->createStub(LogRecordExporterInterface::class));

        $this->assertInstanceOf(MultiLogRecordProcessor::class, $processor);
    }

    public function test_create_from_environment(): void
    {
        $expected = [
            'maxQueueSize' => 10,
            'scheduledDelayNanos' => 2 * 1_000_000,
            'maxExportBatchSize' => 1,
        ];
        $this->setEnvironmentVariable(Variables::OTEL_PHP_LOGS_PROCESSOR, 'batch');
        $this->setEnvironmentVariable(Variables::OTEL_BLRP_MAX_QUEUE_SIZE, 10);
        $this->setEnvironmentVariable(Variables::OTEL_BLRP_SCHEDULE_DELAY, 2);
        $this->setEnvironmentVariable(Variables::OTEL_BLRP_EXPORT_TIMEOUT, 3);
        $this->setEnvironmentVariable(Variables::OTEL_BLRP_MAX_EXPORT_BATCH_SIZE, 1);

        $processor = (new LogRecordProcessorFactory())->create($this->createStub(LogRecordExporterInterface::class));
        $this->assertInstanceOf(BatchLogRecordProcessor::class, $processor);

        $reflection = new ReflectionClass($processor);
        foreach ($expected as $propertyName => $value) {
            $property = $reflection->getProperty($propertyName);
            $this->assertSame($value, $property->getValue($processor));
        }
    }

    /**
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.62.0/specification/configuration/common.md#numeric
     */
    public function test_create_ignores_out_of_range_batch_settings(): void
    {
        Logging::disable();
        $expected = [
            'maxQueueSize' => Defaults::OTEL_BLRP_MAX_QUEUE_SIZE,
            'scheduledDelayNanos' => Defaults::OTEL_BLRP_SCHEDULE_DELAY * 1_000_000,
            'maxExportBatchSize' => Defaults::OTEL_BLRP_MAX_EXPORT_BATCH_SIZE,
        ];
        $this->setEnvironmentVariable(Variables::OTEL_PHP_LOGS_PROCESSOR, 'batch');
        $this->setEnvironmentVariable(Variables::OTEL_BLRP_MAX_QUEUE_SIZE, '0');
        $this->setEnvironmentVariable(Variables::OTEL_BLRP_SCHEDULE_DELAY, '-1');
        $this->setEnvironmentVariable(Variables::OTEL_BLRP_EXPORT_TIMEOUT, '-1');
        $this->setEnvironmentVariable(Variables::OTEL_BLRP_MAX_EXPORT_BATCH_SIZE, '0');

        $processor = (new LogRecordProcessorFactory())->create($this->createStub(LogRecordExporterInterface::class));
        $this->assertInstanceOf(BatchLogRecordProcessor::class, $processor);

        $reflection = new ReflectionClass($processor);
        foreach ($expected as $propertyName => $value) {
            $this->assertSame($value, $reflection->getProperty($propertyName)->getValue($processor));
        }
    }
}
