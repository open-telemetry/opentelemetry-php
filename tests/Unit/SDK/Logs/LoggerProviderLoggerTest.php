<?php

declare(strict_types=1);

namespace OpenTelemetry\Tests\Unit\SDK\Logs;

use OpenTelemetry\API\Behavior\Internal\ConfiguredLogger;
use OpenTelemetry\API\Behavior\Internal\Logging;
use OpenTelemetry\API\Behavior\Internal\LogWriter\LogWriterInterface;
use OpenTelemetry\API\Behavior\LogsMessagesTrait;
use OpenTelemetry\API\Common\Time\Clock;
use OpenTelemetry\API\Logs\LoggerInterface as ApiLoggerInterface;
use OpenTelemetry\API\Logs\LogRecord;
use OpenTelemetry\SDK\Common\Attribute\Attributes;
use OpenTelemetry\SDK\Common\Instrumentation\InstrumentationScopeFactory;
use OpenTelemetry\SDK\Logs\Logger;
use OpenTelemetry\SDK\Logs\LoggerProvider;
use OpenTelemetry\SDK\Logs\LoggerProviderBuilder;
use OpenTelemetry\SDK\Logs\LoggerSharedState;
use OpenTelemetry\SDK\Logs\LogRecordExporterInterface;
use OpenTelemetry\SDK\Logs\LogRecordProcessorInterface;
use OpenTelemetry\SDK\Logs\Processor\BatchLogRecordProcessor;
use OpenTelemetry\SDK\Logs\Processor\NoopLogRecordProcessor;
use OpenTelemetry\Tests\TestState;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;
use Psr\Log\NullLogger;
use RuntimeException;

#[CoversClass(LoggerProvider::class)]
#[CoversClass(LoggerProviderBuilder::class)]
#[CoversClass(LoggerSharedState::class)]
#[CoversClass(Logger::class)]
#[CoversClass(BatchLogRecordProcessor::class)]
class LoggerProviderLoggerTest extends TestCase
{
    use TestState;

    private LogWriterInterface&MockObject $globalWriter;

    #[\Override]
    public function setUp(): void
    {
        $this->globalWriter = $this->createMock(LogWriterInterface::class);
        Logging::setLogWriter($this->globalWriter);
        $this->setEnvironmentVariable('OTEL_LOGRECORD_ATTRIBUTE_COUNT_LIMIT', 1);
    }

    public function test_logger_logs_to_injected_logger(): void
    {
        $this->globalWriter->expects($this->never())->method('write');
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('log')->with(
            LogLevel::WARNING,
            'Dropped log attributes',
            $this->callback(static fn (array $context): bool => $context['source'] === Logger::class && $context['attributes'] === 1),
        );

        $this->emitWithTwoAttributes($this->loggerProvider(logger: $logger)->getLogger('test'));
    }

    public function test_builder_passes_logger_to_logger(): void
    {
        $this->globalWriter->expects($this->never())->method('write');
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('log')->with(
            LogLevel::WARNING,
            'Dropped log attributes',
            $this->callback(static fn (array $context): bool => $context['source'] === Logger::class),
        );

        $this->emitWithTwoAttributes((new LoggerProviderBuilder())->setLogger($logger)->build()->getLogger('test'));
    }

    public function test_batch_log_record_processor_logs_to_injected_logger(): void
    {
        $this->globalWriter->expects($this->never())->method('write');
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('log')->with(
            LogLevel::WARNING,
            $this->stringContains('exceeds maximum queue size'),
            $this->callback(static fn (array $context): bool => $context['source'] === BatchLogRecordProcessor::class),
        );

        new BatchLogRecordProcessor(
            $this->createStub(LogRecordExporterInterface::class),
            Clock::getDefault(),
            maxQueueSize: 1,
            maxExportBatchSize: 2,
            logger: $logger,
        );
    }

    public function test_batch_log_record_processor_logs_export_error_to_injected_logger(): void
    {
        $this->globalWriter->expects($this->never())->method('write');
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('log')->with(
            LogLevel::ERROR,
            'Unhandled export error',
            $this->callback(static fn (array $context): bool => $context['source'] === BatchLogRecordProcessor::class),
        );

        $processor = new BatchLogRecordProcessor($this->failingExporter(), Clock::getDefault(), logger: $logger);
        $this->emit($processor);
        $processor->forceFlush();
    }

    public function test_batch_log_record_processor_subclass_can_declare_its_own_logging(): void
    {
        $this->globalWriter->expects($this->never())->method('write');
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('log')->with(
            LogLevel::WARNING,
            $this->stringContains('exceeds maximum queue size'),
        );

        new class($this->createStub(LogRecordExporterInterface::class), Clock::getDefault(), maxQueueSize: 1, maxExportBatchSize: 2, logger: $logger) extends BatchLogRecordProcessor {
            use LogsMessagesTrait;

            protected function logger(): LoggerInterface
            {
                return new NullLogger();
            }
        };
    }

    public function test_injected_level_applies_instead_of_global_level(): void
    {
        Logging::setLogLevel('error');
        $this->globalWriter->expects($this->once())->method('write')->with(
            LogLevel::WARNING,
            'Dropped log attributes',
            $this->callback(static fn (array $context): bool => $context['source'] === Logger::class),
        );

        $this->emitWithTwoAttributes($this->loggerProvider(logger: new ConfiguredLogger('warning'))->getLogger('test'));
    }

    public function test_without_logger_writes_to_global_writer(): void
    {
        $this->globalWriter->expects($this->once())->method('write')->with(
            LogLevel::WARNING,
            'Dropped log attributes',
            $this->callback(static fn (array $context): bool => $context['source'] === Logger::class),
        );

        $this->emitWithTwoAttributes($this->loggerProvider()->getLogger('test'));
    }

    public function test_without_logger_uses_global_level(): void
    {
        Logging::setLogLevel('error');
        $this->globalWriter->expects($this->never())->method('write');

        $this->emitWithTwoAttributes($this->loggerProvider()->getLogger('test'));
    }

    public function test_failing_logger_does_not_break_caller(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('log')->willThrowException(new RuntimeException('logger failed'));

        $this->emitWithTwoAttributes($this->loggerProvider(logger: $logger)->getLogger('test'));
    }

    private function loggerProvider(?LoggerInterface $logger = null): LoggerProvider
    {
        return new LoggerProvider(
            NoopLogRecordProcessor::getInstance(),
            new InstrumentationScopeFactory(Attributes::factory()),
            logger: $logger ?? new ConfiguredLogger(),
        );
    }

    private function emitWithTwoAttributes(ApiLoggerInterface $logger): void
    {
        $logger->emit((new LogRecord('body'))->setAttributes(['a' => 1, 'b' => 2]));
    }

    private function emit(LogRecordProcessorInterface $processor): void
    {
        (new LoggerProvider($processor, new InstrumentationScopeFactory(Attributes::factory())))
            ->getLogger('test')
            ->emit(new LogRecord('body'));
    }

    private function failingExporter(): LogRecordExporterInterface
    {
        $exporter = $this->createStub(LogRecordExporterInterface::class);
        $exporter->method('export')->willThrowException(new RuntimeException('export failed'));

        return $exporter;
    }
}
