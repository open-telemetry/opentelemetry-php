<?php

declare(strict_types=1);

namespace OpenTelemetry\Tests\Integration\SDK\Metrics;

use OpenTelemetry\SDK\Metrics\Data\Histogram;
use OpenTelemetry\SDK\Metrics\Exemplar\ExemplarFilter\AllExemplarFilter;
use OpenTelemetry\SDK\Metrics\MeterProvider;
use OpenTelemetry\SDK\Metrics\MetricExporter\InMemoryExporter;
use OpenTelemetry\SDK\Metrics\MetricReader\ExportingReader;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

#[CoversNothing]
class ExemplarTest extends TestCase
{
    public function test_each_series_keeps_its_exemplar(): void
    {
        $exporter = new InMemoryExporter();
        $reader = new ExportingReader($exporter);
        $meterProvider = MeterProvider::builder()
            ->addReader($reader)
            ->setExemplarFilter(new AllExemplarFilter())
            ->build();

        $histogram = $meterProvider->getMeter('test')->createHistogram('http.server.request.duration');
        $histogram->record(0.2, ['http.route' => '/a']);
        $histogram->record(0.2, ['http.route' => '/b']);

        $reader->collect();
        $metrics = $exporter->collect(true);

        $this->assertCount(1, $metrics);
        $data = $metrics[0]->data;
        $this->assertInstanceOf(Histogram::class, $data);
        $this->assertCount(2, $data->dataPoints);
        foreach ($data->dataPoints as $dataPoint) {
            $this->assertCount(1, $dataPoint->exemplars, (string) $dataPoint->attributes->get('http.route'));
        }
    }
}
