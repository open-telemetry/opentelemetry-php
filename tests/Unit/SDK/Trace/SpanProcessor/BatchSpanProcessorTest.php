<?php

declare(strict_types=1);

namespace OpenTelemetry\Tests\Unit\SDK\Trace\SpanProcessor;

use function array_column;
use InvalidArgumentException;
use LogicException;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryTestCase;
use OpenTelemetry\API\Behavior\Internal\Logging;
use OpenTelemetry\API\Behavior\Internal\LogWriter\LogWriterInterface;
use OpenTelemetry\API\Common\Time\Clock;
use OpenTelemetry\API\Common\Time\ClockInterface;
use OpenTelemetry\API\Common\Time\TestClock;
use OpenTelemetry\API\Trace as API;
use OpenTelemetry\Context\Context;
use OpenTelemetry\SDK\Common\Export\PartialSuccessInterface;
use OpenTelemetry\SDK\Common\Future\CompletedFuture;
use OpenTelemetry\SDK\Metrics\Data\Sum;
use OpenTelemetry\SDK\Metrics\MetricExporter\InMemoryExporter;
use OpenTelemetry\SDK\Metrics\MetricReader\ExportingReader;
use OpenTelemetry\SDK\Trace\ReadWriteSpanInterface;
use OpenTelemetry\SDK\Trace\SpanDataInterface;
use OpenTelemetry\SDK\Trace\SpanExporterInterface;
use OpenTelemetry\SDK\Trace\SpanProcessor\BatchSpanProcessor;
use OpenTelemetry\SDK\Trace\SpanProcessor\BatchSpanProcessorBuilder;
use OpenTelemetry\SDK\Trace\SpanProcessorInterface;
use OpenTelemetry\Tests\TestState;
use OpenTelemetry\Tests\Unit\SDK\Util\MeterProviderFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\DoesNotPerformAssertions;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use Psr\Log\LogLevel;

#[CoversClass(BatchSpanProcessor::class)]
class BatchSpanProcessorTest extends MockeryTestCase
{
    use TestState;

    private TestClock $testClock;
    /** @var LogWriterInterface&MockObject $logWriter */
    private LogWriterInterface $logWriter;

    #[\Override]
    protected function setUp(): void
    {
        $this->logWriter = $this->createMock(LogWriterInterface::class);
        Logging::setLogWriter($this->logWriter);
        $this->testClock = new TestClock();

        Clock::setDefault($this->testClock);
    }

    public function test_export_batch_size_met(): void
    {
        $batchSize = 3;
        $queueSize = 5; // queue is larger than batch
        $exportDelay = 3;
        $spans = [];
        $timeout = 3000;

        for ($i = 0; $i < $batchSize; $i++) {
            $spans[] = $this->createSampledSpanMock();
        }

        $exporter = $this->createMock(SpanExporterInterface::class);
        $exporter->expects($this->atLeastOnce())->method('export');

        /** @var SpanExporterInterface $exporter */
        $processor = new BatchSpanProcessor(
            $exporter,
            $this->testClock,
            $queueSize,
            $exportDelay,
            $timeout,
            $batchSize
        );

        foreach ($spans as $span) {
            $processor->onEnd($span);
        }
    }

    #[DataProvider('scheduledDelayProvider')]
    public function test_export_scheduled_delay(int $exportDelay, int $advanceByNano, bool $expectedFlush): void
    {
        $batchSize = 2;
        $queueSize = 5;
        $timeout = 3000;
        $spans = [];

        for ($i = 0; $i < $batchSize; $i++) {
            $spans[] = $this->createSampledSpanMock();
        }

        $exporter = $this->createMock(SpanExporterInterface::class);
        $exporter->expects($this->exactly($expectedFlush ? 1 : 0))->method('export');

        /** @var SpanExporterInterface $exporter */
        $processor = new BatchSpanProcessor(
            $exporter,
            $this->testClock,
            $queueSize,
            $exportDelay,
            $timeout,
            $batchSize + 1
        );

        foreach ($spans as $i => $span) {
            if (1 === $i) {
                $this->testClock->advance($advanceByNano);
            }
            $processor->onEnd($span);
        }
    }

    public static function scheduledDelayProvider(): array
    {
        return [
            'no clock advance' => [1000, 0, false],
            'clock advance less than threshold' => [1000, 999 * ClockInterface::NANOS_PER_MILLISECOND, false],
            'clock advance equals threshold' => [1000, 1000 * ClockInterface::NANOS_PER_MILLISECOND, false],
            'clock advance exceeds threshold' => [1000, 1001 * ClockInterface::NANOS_PER_MILLISECOND, true],
            'zero delay, clock advance' => [0, 1, true],
        ];
    }

    public function test_export_delay_limit_reached_partially_filled_batch(): void
    {
        $batchSize = 4;
        $queueSize = 5;
        $exportDelay = 1;
        $timeout = 3000;

        $spans = [];
        for ($i = 0; $i < $batchSize - 1; $i++) {
            $spans[] = $this->createSampledSpanMock();
        }

        $exporter = Mockery::mock(SpanExporterInterface::class);
        $exporter
            ->expects('export')
            ->with(
                Mockery::on(
                    function (array $spans) {
                        $this->assertCount(3, $spans);
                        $this->assertInstanceOf(SpanDataInterface::class, $spans[0]);

                        return true;
                    }
                )
            )
            ->andReturn(new CompletedFuture(0));

        /** @var SpanExporterInterface $exporter */
        $processor = new BatchSpanProcessor(
            $exporter,
            $this->testClock,
            $queueSize,
            $exportDelay,
            $timeout,
            $batchSize
        );

        foreach ($spans as $idx => $span) {
            $processor->onEnd($span);

            if (1 === $idx) {
                // Advance the clock to force a timeout flush.
                $this->testClock->advanceSeconds();
            }
        }
    }

    public function test_export_delay_limit_not_reached_partially_filled_batch(): void
    {
        $batchSize = 3;
        $queueSize = 5;
        $exportDelay = 2;
        $timeout = 3000;

        $exporter = $this->createMock(SpanExporterInterface::class);
        $exporter->expects($this->never())->method('export');

        /** @var SpanExporterInterface $exporter */
        $processor = new BatchSpanProcessor(
            $exporter,
            $this->testClock,
            $queueSize,
            $exportDelay,
            $timeout,
            $batchSize
        );

        for ($i = 0; $i < $batchSize - 1; $i++) {
            $mock_span = $this->createSampledSpanMock();
            $processor->onEnd($mock_span);
        }
    }

    /**
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/main/specification/trace/sdk.md#shutdown-1
     */
    public function test_export_includes_force_flush_on_shutdown(): void
    {
        $batchSize = 3;

        $exporter = $this->createMock(SpanExporterInterface::class);
        $exporter->expects($this->once())->method('export');
        $exporter->expects($this->once())->method('shutdown');

        $proc = new BatchSpanProcessor($exporter, $this->createStub(ClockInterface::class));

        for ($i = 0; $i < $batchSize - 1; $i++) {
            $mock_span = $this->createSampledSpanMock();
            $proc->onEnd($mock_span);
        }

        $proc->shutdown();
    }

    public function test_export_after_shutdown(): void
    {
        $exporter = $this->createMock(SpanExporterInterface::class);
        $exporter->expects($this->atLeastOnce())->method('shutdown');

        $proc = new BatchSpanProcessor($exporter, $this->createStub(ClockInterface::class));
        $proc->shutdown();

        $span = $this->createSampledSpanMock();
        $proc->onStart($span, Context::getCurrent());
        $proc->onEnd($span);
        $proc->forceFlush();
        $proc->shutdown();
    }

    public function test_export_only_sampled_spans(): void
    {
        $sampledSpan = $this->createSampledSpanMock();
        $nonSampledSpan = $this->createNonSampledSpanMock();

        $exporter = Mockery::mock(SpanExporterInterface::class);
        $exporter->expects('forceFlush');
        $exporter
            ->expects('export')
            ->with(
                Mockery::on(
                    function (array $spans) use ($sampledSpan) {
                        $this->assertCount(1, $spans);
                        $this->assertEquals($sampledSpan->toSpanData(), $spans[0]);

                        return true;
                    }
                )
            )
            ->andReturn(new CompletedFuture(0));

        $batchProcessor = new BatchSpanProcessor($exporter, $this->testClock);
        foreach ([$sampledSpan, $nonSampledSpan] as $span) {
            $batchProcessor->onEnd($span);
        }

        $batchProcessor->forceFlush();
    }

    /**
     * @psalm-suppress UndefinedVariable
     */
    public function test_force_flush_ended_spans(): void
    {
        $batchSize = 3;
        $queueSize = 3;
        $exportDelay = 2;
        $timeout = 3000;

        $exporter = Mockery::mock(SpanExporterInterface::class);
        $exporter->expects('forceFlush');
        $exporter
            ->expects('export')
            ->with(
                Mockery::on(
                    function (array $spans) {
                        $this->assertCount(2, $spans);
                        $this->assertInstanceOf(SpanDataInterface::class, $spans[0]);

                        return true;
                    }
                )
            )
            ->andReturn(new CompletedFuture(0));

        $processor = new BatchSpanProcessor(
            $exporter,
            $this->testClock,
            $queueSize,
            $exportDelay,
            $timeout,
            $batchSize
        );

        for ($i = 0; $i < $batchSize - 1; $i++) {
            $span = $this->createSampledSpanMock();
            $processor->onEnd($span);
        }

        $processor->forceFlush();
    }

    public function test_queue_size_exceeded_drops_spans(): void
    {
        $exporter = $this->createMock(SpanExporterInterface::class);
        $processor = new BatchSpanProcessor($exporter, $this->testClock, 5, 5000, 30000, 5);

        $matcher = $this->exactly(2);
        $exporter->expects($matcher)->method('export')->willReturnCallback(function (iterable $batch) use ($processor, $matcher) {
            if ($matcher->numberOfInvocations() > 1) {
                $this->assertCount(3, $batch);
            } else {
                for ($i = 0; $i < 5; $i++) {
                    $span = $this->createSampledSpanMock();
                    $processor->onStart($span, Context::getCurrent());
                    $processor->onEnd($span);
                }
            }

            return 0;
        });

        $span = $this->createSampledSpanMock();
        $processor->onStart($span, Context::getCurrent());
        $processor->onEnd($span);
        $processor->onStart($span, Context::getCurrent());
        $processor->onEnd($span);

        $processor->forceFlush();
        $processor->forceFlush();
    }

    public function test_force_flush_applies_only_to_current_spans(): void
    {
        $exporter = $this->createMock(SpanExporterInterface::class);
        $processor = new BatchSpanProcessor($exporter, $this->testClock);

        $exporter->expects($this->exactly(1))->method('export')->willReturnCallback(function (iterable $batch) use ($processor) {
            $this->assertCount(1, $batch);

            $span = $this->createSampledSpanMock();
            $processor->onStart($span, Context::getCurrent());
            $processor->onEnd($span);

            return 0;
        });

        $span = $this->createSampledSpanMock();
        $processor->onStart($span, Context::getCurrent());
        $processor->onEnd($span);

        $processor->forceFlush();
    }

    public function test_shutdown_shutdowns_exporter(): void
    {
        $exporter = $this->createMock(SpanExporterInterface::class);
        $processor = new BatchSpanProcessor($exporter, $this->testClock);

        $exporter->expects($this->once())->method('shutdown');
        $processor->shutdown();
    }

    public function test_throwing_exporter_export(): void
    {
        $exporter = $this->createMock(SpanExporterInterface::class);
        $exporter->method('forceFlush')->willReturn(true);
        $exporter->method('export')->willThrowException(new LogicException());

        $this->logWriter->expects($this->once())->method('write')->with(LogLevel::ERROR);

        $processor = new BatchSpanProcessor($exporter, $this->testClock);

        $span = $this->createSampledSpanMock();
        $processor->onStart($span, Context::getCurrent());
        $processor->onEnd($span);

        $processor->forceFlush();
    }

    public function test_throwing_exporter_flush(): void
    {
        $exporter = $this->createMock(SpanExporterInterface::class);
        $exporter->method('forceFlush')->willThrowException(new LogicException());

        $this->expectException(LogicException::class);

        $processor = new BatchSpanProcessor($exporter, $this->testClock);
        $span = $this->createSampledSpanMock();
        $processor->onStart($span, Context::getCurrent());
        $processor->onEnd($span);

        $processor->forceFlush();
    }

    public function test_throwing_exporter_flush_cannot_rethrow_in_original_caller_logs_error(): void
    {
        $processor = null;
        $exporter = $this->createMock(SpanExporterInterface::class);
        $exporter->method('forceFlush')->willReturnCallback(function () use (&$processor) {
            /** @var SpanProcessorInterface $processor */
            $span = $this->createSampledSpanMock();
            $processor->onStart($span, Context::getCurrent());
            $processor->onEnd($span);

            return $processor->shutdown();
        });
        $exporter->method('shutdown')->willThrowException(new LogicException());

        $this->logWriter->expects($this->once())->method('write')->with(LogLevel::ERROR);

        $processor = new BatchSpanProcessor($exporter, $this->testClock);

        $span = $this->createSampledSpanMock();
        $processor->onStart($span, Context::getCurrent());
        $processor->onEnd($span);

        $processor->forceFlush();
    }

    public function test_throwing_exporter_flush_rethrows_in_original_caller(): void
    {
        $processor = null;
        $exporter = $this->createMock(SpanExporterInterface::class);
        $exporter->method('forceFlush')->willReturnCallback(function () use (&$processor): never {
            /** @var SpanProcessorInterface $processor */
            $span = $this->createSampledSpanMock();
            $processor->onStart($span, Context::getCurrent());
            $processor->onEnd($span);
            $processor->shutdown();

            throw new LogicException();
        });
        $exporter->expects($this->once())->method('shutdown');

        $this->expectException(LogicException::class);

        $processor = new BatchSpanProcessor($exporter, $this->testClock);

        $span = $this->createSampledSpanMock();
        $processor->onStart($span, Context::getCurrent());
        $processor->onEnd($span);

        $processor->forceFlush();
    }

    public function test_self_diagnostics(): void
    {
        $clock = new TestClock();
        $metrics = new InMemoryExporter();
        $reader = new ExportingReader($metrics);
        $meterProvider = MeterProviderFactory::create($clock, $reader);

        $exporter = $this->createStub(SpanExporterInterface::class);

        $processor = new BatchSpanProcessor(
            $exporter,
            Clock::getDefault(),
            2048,
            5000,
            30000,
            512,
            false,
            $meterProvider,
        );

        $processor->onEnd($this->createSampledSpanMock());
        $processor->forceFlush();

        $reader->collect();
        $this->assertEquals(
            [
                'otel.sdk.processor.span.queue.capacity',
                'otel.sdk.processor.span.queue.size',
                'otel.sdk.processor.span.processed',
                'otel.sdk.exporter.span.inflight',
                'otel.sdk.exporter.span.exported',
            ],
            array_column($metrics->collect(), 'name'),
        );
    }

    public function test_span_processor_throws_on_invalid_max_queue_size(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $exporter = $this->createStub(SpanExporterInterface::class);
        new BatchSpanProcessor($exporter, $this->testClock, -1);
    }

    public function test_span_processor_throws_on_invalid_scheduled_delay(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $exporter = $this->createStub(SpanExporterInterface::class);
        new BatchSpanProcessor($exporter, $this->testClock, 2048, -1);
    }

    public function test_span_processor_throws_on_invalid_export_timeout(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $exporter = $this->createStub(SpanExporterInterface::class);
        new BatchSpanProcessor($exporter, $this->testClock, 2048, 5000, -1);
    }

    /**
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.62.0/specification/configuration/common.md#timeout
     */
    #[DoesNotPerformAssertions]
    public function test_span_processor_accepts_zero_export_timeout(): void
    {
        $exporter = $this->createStub(SpanExporterInterface::class);
        new BatchSpanProcessor($exporter, $this->testClock, 2048, 5000, 0);
    }

    public function test_span_processor_throws_on_invalid_max_export_batch_size(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $exporter = $this->createStub(SpanExporterInterface::class);
        new BatchSpanProcessor($exporter, $this->testClock, 2048, 5000, 30000, -1);
    }

    /**
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.61.0/specification/trace/sdk.md#batching-processor
     */
    public function test_max_export_batch_size_exceeding_max_queue_size_is_clamped_with_warning(): void
    {
        $this->logWriter->expects($this->once())->method('write')->with(LogLevel::WARNING);
        $exporter = $this->createMock(SpanExporterInterface::class);
        $exporter->expects($this->once())->method('export')
            ->with($this->countOf(2))
            ->willReturn(new CompletedFuture(0));

        $processor = new BatchSpanProcessor($exporter, $this->testClock, 2, 5000, 30000, 3);
        $processor->onEnd($this->createSampledSpanMock());
        $processor->onEnd($this->createSampledSpanMock());
    }

    public function test_get_builder(): void
    {
        $exporter = $this->createStub(SpanExporterInterface::class);
        $this->assertInstanceOf(BatchSpanProcessorBuilder::class, BatchSpanProcessor::builder($exporter));
    }

    public function test_self_diagnostics_processed_and_exported_counter_values(): void
    {
        $clock = new TestClock();
        $metrics = new InMemoryExporter();
        $reader = new ExportingReader($metrics);
        $meterProvider = MeterProviderFactory::create($clock, $reader);

        $exporter = $this->createMock(SpanExporterInterface::class);
        $exporter->method('export')->willReturn(new CompletedFuture(null));

        $processor = new BatchSpanProcessor(
            $exporter,
            $this->testClock,
            4,
            5000,
            30000,
            2,
            false,
            $meterProvider,
        );

        $span = $this->createSampledSpanMock();
        $processor->onEnd($span);
        $processor->onEnd($span);
        $processor->forceFlush();

        $reader->collect();

        $byName = array_column($metrics->collect(), null, 'name');
        $processedData = $byName['otel.sdk.processor.span.processed']->data;
        $exportedData = $byName['otel.sdk.exporter.span.exported']->data;
        assert($processedData instanceof Sum);
        assert($exportedData instanceof Sum);
        $processedDps = $processedData->dataPoints;
        $exportedDps = $exportedData->dataPoints;
        assert(is_array($processedDps));
        assert(is_array($exportedDps));

        $successProcessed = array_filter($processedDps, fn ($dp) => $dp->attributes->get('error.type') === null);
        $successExported = array_filter($exportedDps, fn ($dp) => $dp->attributes->get('error.type') === null);

        $this->assertCount(1, $successProcessed);
        $successProcessedDp = reset($successProcessed);
        assert($successProcessedDp !== false);
        $this->assertSame(2, $successProcessedDp->value);
        $this->assertCount(1, $successExported);
        $successExportedDp = reset($successExported);
        assert($successExportedDp !== false);
        $this->assertSame(2, $successExportedDp->value);
    }

    public function test_self_diagnostics_dropped_span_increments_processed_with_error(): void
    {
        $clock = new TestClock();
        $metrics = new InMemoryExporter();
        $reader = new ExportingReader($metrics);
        $meterProvider = MeterProviderFactory::create($clock, $reader);

        $exporter = $this->createMock(SpanExporterInterface::class);
        $exporter->expects($this->never())->method('export');

        $processor = new BatchSpanProcessor(
            $exporter,
            $this->testClock,
            2,
            5000,
            30000,
            2,
            false,
            $meterProvider,
        );

        $span = $this->createSampledSpanMock();
        $processor->onEnd($span);
        $processor->onEnd($span);
        // queue full — this span must be dropped
        $processor->onEnd($span);

        $reader->collect();

        $byName = array_column($metrics->collect(), null, 'name');
        $processedData = $byName['otel.sdk.processor.span.processed']->data;
        assert($processedData instanceof Sum);
        $processedDps = $processedData->dataPoints;
        assert(is_array($processedDps));

        $droppedDps = array_filter($processedDps, fn ($dp) => $dp->attributes->get('error.type') === 'queue_full');
        $this->assertCount(1, $droppedDps);
        $droppedDp = reset($droppedDps);
        assert($droppedDp !== false);
        $this->assertSame(1, $droppedDp->value);
    }

    public function test_self_diagnostics_failed_export_sets_error_type_on_exported_only(): void
    {
        $exporter = $this->createMock(SpanExporterInterface::class);
        $exporter->method('export')->willReturn(new CompletedFuture(false));

        $this->assertSelfDiagnosticsForFailedExport($exporter, '_OTHER');
    }

    public function test_self_diagnostics_throwing_export_sets_error_type_on_exported_only(): void
    {
        $exporter = $this->createMock(SpanExporterInterface::class);
        $exporter->method('export')->willThrowException(new LogicException());

        $this->logWriter->expects($this->once())->method('write')->with(LogLevel::ERROR);

        $this->assertSelfDiagnosticsForFailedExport($exporter, LogicException::class);
    }

    public function test_self_diagnostics_partial_success_rejects_at_most_the_batch(): void
    {
        /** @var SpanExporterInterface&PartialSuccessInterface&Stub $exporter */
        $exporter = $this->createStubForIntersectionOfInterfaces([SpanExporterInterface::class, PartialSuccessInterface::class]);
        $exporter->method('export')->willReturn(new CompletedFuture(false));
        $exporter->method('getLastRejectedCount')->willReturn(5);

        $this->assertSelfDiagnosticsForFailedExport($exporter, 'rejected');
    }

    public function test_self_diagnostics_processed_is_counted_when_export_is_called(): void
    {
        $clock = new TestClock();
        $metrics = new InMemoryExporter();
        $reader = new ExportingReader($metrics);
        $meterProvider = MeterProviderFactory::create($clock, $reader);

        $processedAtExport = null;
        $exporter = $this->createMock(SpanExporterInterface::class);
        $exporter->method('export')->willReturnCallback(function () use ($reader, $metrics, &$processedAtExport) {
            $reader->collect();
            $processedData = array_column($metrics->collect(), null, 'name')['otel.sdk.processor.span.processed']->data;
            assert($processedData instanceof Sum);
            $processedDps = $processedData->dataPoints;
            $processedAtExport = reset($processedDps)->value;

            return new CompletedFuture(true);
        });

        $processor = new BatchSpanProcessor(
            $exporter,
            $this->testClock,
            4,
            5000,
            30000,
            2,
            false,
            $meterProvider,
        );

        $span = $this->createSampledSpanMock();
        $processor->onEnd($span);
        $processor->onEnd($span);
        $processor->forceFlush();

        $this->assertSame(2, $processedAtExport);
    }

    private function assertSelfDiagnosticsForFailedExport(SpanExporterInterface $exporter, string $errorType): void
    {
        $clock = new TestClock();
        $metrics = new InMemoryExporter();
        $reader = new ExportingReader($metrics);
        $meterProvider = MeterProviderFactory::create($clock, $reader);

        $processor = new BatchSpanProcessor(
            $exporter,
            $this->testClock,
            4,
            5000,
            30000,
            2,
            false,
            $meterProvider,
        );

        $span = $this->createSampledSpanMock();
        $processor->onEnd($span);
        $processor->onEnd($span);
        $processor->forceFlush();

        $reader->collect();

        $byName = array_column($metrics->collect(), null, 'name');
        $processedData = $byName['otel.sdk.processor.span.processed']->data;
        $exportedData = $byName['otel.sdk.exporter.span.exported']->data;
        assert($processedData instanceof Sum);
        assert($exportedData instanceof Sum);
        $processedDps = $processedData->dataPoints;
        $exportedDps = $exportedData->dataPoints;
        assert(is_array($processedDps));
        assert(is_array($exportedDps));

        $this->assertCount(1, $processedDps);
        $processedDp = reset($processedDps);
        $this->assertNull($processedDp->attributes->get('error.type'));
        $this->assertSame(2, $processedDp->value);

        $this->assertCount(1, $exportedDps);
        $exportedDp = reset($exportedDps);
        $this->assertSame($errorType, $exportedDp->attributes->get('error.type'));
        $this->assertSame(2, $exportedDp->value);
    }

    private function createSampledSpanMock()
    {
        $spanContext = $this->createConfiguredMock(API\SpanContextInterface::class, ['isSampled' => true]);

        return $this->createConfiguredMock(ReadWriteSpanInterface::class, ['getContext' => $spanContext]);
    }

    private function createNonSampledSpanMock()
    {
        $spanContext = $this->createConfiguredMock(API\SpanContextInterface::class, ['isSampled' => false]);

        return $this->createConfiguredMock(ReadWriteSpanInterface::class, ['getContext' => $spanContext]);
    }
}
