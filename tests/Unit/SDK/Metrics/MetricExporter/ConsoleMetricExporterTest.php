<?php

declare(strict_types=1);

namespace OpenTelemetry\Tests\Unit\SDK\Metrics\MetricExporter;

use function fopen;
use function fseek;
use OpenTelemetry\SDK\Common\Attribute\Attributes;
use OpenTelemetry\SDK\Common\Export\Stream\StreamTransport;
use OpenTelemetry\SDK\Common\Instrumentation\InstrumentationScope;
use OpenTelemetry\SDK\Metrics\Data\Gauge;
use OpenTelemetry\SDK\Metrics\Data\Histogram;
use OpenTelemetry\SDK\Metrics\Data\HistogramDataPoint;
use OpenTelemetry\SDK\Metrics\Data\Metric;
use OpenTelemetry\SDK\Metrics\Data\Temporality;
use OpenTelemetry\SDK\Metrics\InstrumentType;
use OpenTelemetry\SDK\Metrics\MetricExporter\ConsoleMetricExporter;
use OpenTelemetry\SDK\Metrics\MetricMetadataInterface;
use OpenTelemetry\SDK\Metrics\TemporalityPreference;
use OpenTelemetry\SDK\Resource\ResourceInfoFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use function stream_get_contents;

#[CoversClass(ConsoleMetricExporter::class)]
final class ConsoleMetricExporterTest extends TestCase
{
    private $stream;
    private ConsoleMetricExporter $exporter;

    #[\Override]
    public function setUp(): void
    {
        $stream = fopen('php://memory', 'a+b');
        $this->assertIsResource($stream);
        $this->stream = $stream;
        $this->exporter = new ConsoleMetricExporter(null, new StreamTransport($this->stream, 'application/json'));
    }

    /**
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.64.0/specification/common/instrumentation-scope.md#instrumentation-scope
     */
    public function test_groups_metrics_by_instrumentation_scope(): void
    {
        $resource = ResourceInfoFactory::emptyResource();
        $http = new InstrumentationScope('http', null, null, Attributes::create([]));
        $queue = new InstrumentationScope('queue', null, null, Attributes::create([]));
        $client = new InstrumentationScope('http', null, null, Attributes::create(['role' => 'client']));

        $this->assertTrue($this->exporter->export([
            new Metric($http, $resource, 'requests', null, null, new Gauge([])),
            new Metric($queue, $resource, 'jobs', null, null, new Gauge([])),
            new Metric(clone $http, $resource, 'responses', null, null, new Gauge([])),
            new Metric($client, $resource, 'connections', null, null, new Gauge([])),
        ]));

        fseek($this->stream, 0);
        $scopes = json_decode(stream_get_contents($this->stream), true, flags: JSON_THROW_ON_ERROR)['scopes'];

        $this->assertSame(['http', 'queue', 'http'], array_column($scopes, 'name'));
        $this->assertSame(['requests', 'responses'], array_column($scopes[0]['metrics'], 'name'));
        $this->assertSame(['jobs'], array_column($scopes[1]['metrics'], 'name'));
        $this->assertSame(['role' => 'client'], $scopes[2]['attributes']);
        $this->assertSame(['connections'], array_column($scopes[2]['metrics'], 'name'));
    }

    public function test_exports_non_finite_values(): void
    {
        $this->assertTrue($this->exporter->export([
            new Metric(
                new InstrumentationScope('test', null, null, Attributes::create([])),
                ResourceInfoFactory::emptyResource(),
                'test',
                null,
                null,
                new Histogram([
                    new HistogramDataPoint(1, 5, NAN, NAN, [1, 0], [10, INF], Attributes::create(['foo' => 'bar']), 17, 42),
                ], Temporality::CUMULATIVE),
            ),
        ]));

        fseek($this->stream, 0);
        $output = json_decode(stream_get_contents($this->stream), true, flags: JSON_THROW_ON_ERROR);
        $dataPoint = $output['scopes'][0]['metrics'][0]['data']['dataPoints'][0];

        $this->assertSame('NaN', $dataPoint['min']);
        $this->assertSame('NaN', $dataPoint['max']);
        $this->assertSame([10, 'Infinity'], $dataPoint['explicitBounds']);
        $this->assertSame(['foo' => 'bar'], $dataPoint['attributes']);
    }

    public function test_shutdown_shuts_down_transport(): void
    {
        $this->assertTrue($this->exporter->shutdown());
        $this->assertFalse($this->exporter->shutdown());
    }

    public function test_export_after_shutdown_fails(): void
    {
        $this->exporter->shutdown();

        $this->assertFalse($this->exporter->export([]));
    }

    /**
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.62.0/specification/metrics/sdk_exporters/otlp.md#additional-environment-variable-configuration
     */
    public function test_temporality_preference_selects_by_instrument_type(): void
    {
        $exporter = new ConsoleMetricExporter(TemporalityPreference::delta(), new StreamTransport($this->stream, 'application/json'));
        $metric = $this->createStub(MetricMetadataInterface::class);
        $metric->method('instrumentType')->willReturn(InstrumentType::UP_DOWN_COUNTER);

        $this->assertSame(Temporality::CUMULATIVE, $exporter->temporality($metric));
    }
}
