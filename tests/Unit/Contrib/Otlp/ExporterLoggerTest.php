<?php

declare(strict_types=1);

namespace OpenTelemetry\Tests\Unit\Contrib\Otlp;

use OpenTelemetry\API\Behavior\Internal\Logging;
use OpenTelemetry\API\Behavior\Internal\LogWriter\LogWriterInterface;
use OpenTelemetry\API\Behavior\LogsMessagesTrait;
use OpenTelemetry\Contrib\Otlp\ContentTypes;
use OpenTelemetry\Contrib\Otlp\LogsExporter;
use OpenTelemetry\Contrib\Otlp\MetricExporter;
use OpenTelemetry\Contrib\Otlp\SpanExporter;
use Opentelemetry\Proto\Collector\Logs\V1\ExportLogsPartialSuccess;
use Opentelemetry\Proto\Collector\Logs\V1\ExportLogsServiceResponse;
use Opentelemetry\Proto\Collector\Metrics\V1\ExportMetricsPartialSuccess;
use Opentelemetry\Proto\Collector\Metrics\V1\ExportMetricsServiceResponse;
use Opentelemetry\Proto\Collector\Trace\V1\ExportTracePartialSuccess;
use Opentelemetry\Proto\Collector\Trace\V1\ExportTraceServiceResponse;
use OpenTelemetry\SDK\Common\Export\Stream\StreamTransport;
use OpenTelemetry\SDK\Common\Export\TransportInterface;
use OpenTelemetry\SDK\Common\Future\CompletedFuture;
use OpenTelemetry\SDK\Common\Future\ErrorFuture;
use OpenTelemetry\SDK\Common\Future\FutureInterface;
use OpenTelemetry\Tests\TestState;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;
use Psr\Log\NullLogger;
use RuntimeException;

#[CoversClass(SpanExporter::class)]
#[CoversClass(MetricExporter::class)]
#[CoversClass(LogsExporter::class)]
final class ExporterLoggerTest extends TestCase
{
    use TestState;

    private LogWriterInterface&MockObject $globalWriter;

    #[\Override]
    public function setUp(): void
    {
        $this->globalWriter = $this->createMock(LogWriterInterface::class);
        Logging::setLogWriter($this->globalWriter);
    }

    /**
     * @param class-string<SpanExporter|MetricExporter|LogsExporter> $class
     */
    #[DataProvider('exporterProvider')]
    public function test_export_failure_logs_to_injected_logger(string $class): void
    {
        $this->globalWriter->expects($this->never())->method('write');
        $logger = $this->expectLog(LogLevel::ERROR, 'Export failure', $class);

        $this->assertFalse($this->export($class, new ErrorFuture(new RuntimeException('send failed')), $logger));
    }

    /**
     * @param class-string<SpanExporter|MetricExporter|LogsExporter> $class
     */
    #[DataProvider('exporterProvider')]
    public function test_rejected_items_log_to_injected_logger(string $class, string $rejected): void
    {
        $this->globalWriter->expects($this->never())->method('write');
        $logger = $this->expectLog(LogLevel::ERROR, 'Export partial success', $class);

        $this->assertFalse($this->export($class, new CompletedFuture($rejected), $logger));
    }

    /**
     * @param class-string<SpanExporter|MetricExporter|LogsExporter> $class
     */
    #[DataProvider('exporterProvider')]
    public function test_partial_success_warning_logs_to_injected_logger(string $class, string $rejected, string $warning): void
    {
        $this->globalWriter->expects($this->never())->method('write');
        $logger = $this->expectLog(LogLevel::WARNING, 'Export success with warnings/suggestions', $class);

        $this->assertTrue($this->export($class, new CompletedFuture($warning), $logger));
    }

    /**
     * @param class-string<SpanExporter|MetricExporter|LogsExporter> $class
     */
    #[DataProvider('exporterProvider')]
    public function test_without_logger_writes_to_global_writer(string $class): void
    {
        $this->globalWriter->expects($this->once())->method('write')->with(LogLevel::ERROR, 'Export failure');

        $this->assertFalse($this->export($class, new ErrorFuture(new RuntimeException('send failed')), null));
    }

    /**
     * @param class-string<SpanExporter|LogsExporter> $class
     */
    #[DataProvider('partialSuccessExporterProvider')]
    public function test_rejected_count_is_kept_until_next_export(string $class, string $rejected): void
    {
        $transport = $this->createStub(TransportInterface::class);
        $transport->method('contentType')->willReturn(ContentTypes::PROTOBUF);
        $transport->method('send')->willReturn(new CompletedFuture($rejected), new CompletedFuture(null));
        $exporter = new $class($transport, new NullLogger());

        $exporter->export([])->await();
        $this->assertSame(1, $exporter->getLastRejectedCount());

        $exporter->export([])->await();
        $this->assertSame(0, $exporter->getLastRejectedCount());
    }

    public function test_logs_exporter_subclass_can_declare_its_own_logging(): void
    {
        $exporter = new class(new StreamTransport(fopen('php://memory', 'a+b'), ContentTypes::PROTOBUF)) extends LogsExporter {
            use LogsMessagesTrait;

            protected function logger(): LoggerInterface
            {
                return new NullLogger();
            }
        };

        $this->assertTrue($exporter->export([])->await());
    }

    public static function exporterProvider(): iterable
    {
        yield 'span' => [
            SpanExporter::class,
            (new ExportTraceServiceResponse())->setPartialSuccess((new ExportTracePartialSuccess())->setRejectedSpans(1))->serializeToString(),
            (new ExportTraceServiceResponse())->setPartialSuccess((new ExportTracePartialSuccess())->setErrorMessage('slow down'))->serializeToString(),
        ];
        yield 'metric' => [
            MetricExporter::class,
            (new ExportMetricsServiceResponse())->setPartialSuccess((new ExportMetricsPartialSuccess())->setRejectedDataPoints(1))->serializeToString(),
            (new ExportMetricsServiceResponse())->setPartialSuccess((new ExportMetricsPartialSuccess())->setErrorMessage('slow down'))->serializeToString(),
        ];
        yield 'logs' => [
            LogsExporter::class,
            (new ExportLogsServiceResponse())->setPartialSuccess((new ExportLogsPartialSuccess())->setRejectedLogRecords(1))->serializeToString(),
            (new ExportLogsServiceResponse())->setPartialSuccess((new ExportLogsPartialSuccess())->setErrorMessage('slow down'))->serializeToString(),
        ];
    }

    public static function partialSuccessExporterProvider(): iterable
    {
        $exporters = iterator_to_array(self::exporterProvider());
        unset($exporters['metric']);

        return $exporters;
    }

    private function expectLog(string $level, string $message, string $class): LoggerInterface&MockObject
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('log')->with(
            $level,
            $message,
            $this->callback(static fn (array $context): bool => $context['source'] === $class),
        );

        return $logger;
    }

    /**
     * @param class-string<SpanExporter|MetricExporter|LogsExporter> $class
     */
    private function export(string $class, FutureInterface $response, ?LoggerInterface $logger): bool
    {
        $args = $logger instanceof LoggerInterface ? ['logger' => $logger] : [];
        $result = (new $class($this->transport($response), ...$args))->export([]);
        if ($result instanceof FutureInterface) {
            $result = $result->await();
        }
        $this->assertIsBool($result);

        return $result;
    }

    private function transport(FutureInterface $response): TransportInterface
    {
        $transport = $this->createStub(TransportInterface::class);
        $transport->method('contentType')->willReturn(ContentTypes::PROTOBUF);
        $transport->method('send')->willReturn($response);

        return $transport;
    }
}
