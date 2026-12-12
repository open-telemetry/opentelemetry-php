<?php

declare(strict_types=1);

namespace OpenTelemetry\Tests\Integration\SDK;

use OpenTelemetry\API\Common\Time\Clock;
use OpenTelemetry\API\Logs\LogRecord;
use OpenTelemetry\Contrib\Otlp\ContentTypes;
use OpenTelemetry\Contrib\Otlp\LogsExporter;
use OpenTelemetry\Contrib\Otlp\SpanExporter;
use Opentelemetry\Proto\Collector\Logs\V1\ExportLogsPartialSuccess;
use Opentelemetry\Proto\Collector\Logs\V1\ExportLogsServiceResponse;
use Opentelemetry\Proto\Collector\Trace\V1\ExportTracePartialSuccess;
use Opentelemetry\Proto\Collector\Trace\V1\ExportTraceServiceResponse;
use OpenTelemetry\SDK\Common\Export\TransportInterface;
use OpenTelemetry\SDK\Common\Future\CompletedFuture;
use OpenTelemetry\SDK\Logs\LoggerProviderBuilder;
use OpenTelemetry\SDK\Logs\Processor\BatchLogRecordProcessor;
use OpenTelemetry\SDK\Metrics\Data\Sum;
use OpenTelemetry\SDK\Metrics\MeterProviderBuilder;
use OpenTelemetry\SDK\Metrics\MeterProviderInterface;
use OpenTelemetry\SDK\Metrics\MetricExporter\InMemoryExporter;
use OpenTelemetry\SDK\Metrics\MetricReader\ExportingReader;
use OpenTelemetry\SDK\Trace\SpanProcessor\BatchSpanProcessor;
use OpenTelemetry\SDK\Trace\TracerProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[CoversClass(BatchSpanProcessor::class)]
#[CoversClass(BatchLogRecordProcessor::class)]
final class BatchProcessorPartialSuccessTest extends TestCase
{
    private InMemoryExporter $metrics;
    private ExportingReader $reader;
    private MeterProviderInterface $meterProvider;

    #[\Override]
    protected function setUp(): void
    {
        $this->metrics = new InMemoryExporter();
        $this->reader = new ExportingReader($this->metrics);
        $this->meterProvider = (new MeterProviderBuilder())->addReader($this->reader)->build();
    }

    /**
     * @see https://github.com/open-telemetry/semantic-conventions/blob/v1.36.0/docs/otel/sdk-metrics.md#metric-otelsdkexporterspanexported
     */
    public function test_span_partial_success_counts_only_rejected_spans_as_failed(): void
    {
        $response = (new ExportTraceServiceResponse())
            ->setPartialSuccess((new ExportTracePartialSuccess())->setRejectedSpans(1))
            ->serializeToString();
        $exporter = new SpanExporter($this->transport($response), new NullLogger());
        $processor = new BatchSpanProcessor($exporter, Clock::getDefault(), autoFlush: false, meterProvider: $this->meterProvider);

        $tracer = (new TracerProvider($processor))->getTracer('test');
        for ($i = 0; $i < 3; $i++) {
            $tracer->spanBuilder('span')->startSpan()->end();
        }
        $processor->forceFlush();

        $this->assertSame(['' => 2, 'rejected' => 1], $this->exportedByErrorType('otel.sdk.exporter.span.exported'));
    }

    /**
     * @see https://github.com/open-telemetry/semantic-conventions/blob/v1.36.0/docs/otel/sdk-metrics.md#metric-otelsdkexporterlogexported
     */
    public function test_log_partial_success_counts_only_rejected_log_records_as_failed(): void
    {
        $response = (new ExportLogsServiceResponse())
            ->setPartialSuccess((new ExportLogsPartialSuccess())->setRejectedLogRecords(1))
            ->serializeToString();
        $exporter = new LogsExporter($this->transport($response), new NullLogger());
        $processor = new BatchLogRecordProcessor($exporter, Clock::getDefault(), autoFlush: false, meterProvider: $this->meterProvider);

        $logger = (new LoggerProviderBuilder())->addLogRecordProcessor($processor)->build()->getLogger('test');
        for ($i = 0; $i < 3; $i++) {
            $logger->emit(new LogRecord('log'));
        }
        $processor->forceFlush();

        $this->assertSame(['' => 2, 'rejected' => 1], $this->exportedByErrorType('otel.sdk.exporter.log.exported'));
    }

    private function transport(string $response): TransportInterface
    {
        $transport = $this->createStub(TransportInterface::class);
        $transport->method('contentType')->willReturn(ContentTypes::PROTOBUF);
        $transport->method('send')->willReturn(new CompletedFuture($response));

        return $transport;
    }

    /**
     * @return array<string, int|float>
     */
    private function exportedByErrorType(string $name): array
    {
        $this->reader->collect();
        $data = array_column($this->metrics->collect(), null, 'name')[$name]->data;
        $this->assertInstanceOf(Sum::class, $data);

        $counts = [];
        foreach ($data->dataPoints as $dataPoint) {
            $counts[(string) $dataPoint->attributes->get('error.type')] = $dataPoint->value;
        }
        ksort($counts);

        return $counts;
    }
}
