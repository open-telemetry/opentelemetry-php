<?php

declare(strict_types=1);

namespace OpenTelemetry\Tests\Unit\Contrib\Otlp;

use OpenTelemetry\API\Behavior\Internal\Logging;
use OpenTelemetry\Contrib\Otlp\MetricExporterFactory;
use OpenTelemetry\SDK\Common\Configuration\KnownValues;
use OpenTelemetry\SDK\Common\Configuration\Variables;
use OpenTelemetry\SDK\Common\Export\TransportFactoryInterface;
use OpenTelemetry\SDK\Common\Export\TransportInterface;
use OpenTelemetry\SDK\Metrics\AggregationTemporalitySelectorInterface;
use OpenTelemetry\SDK\Metrics\Data\Temporality;
use OpenTelemetry\SDK\Metrics\InstrumentType;
use OpenTelemetry\SDK\Metrics\MetricMetadataInterface;
use OpenTelemetry\Tests\TestState;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @psalm-suppress UndefinedInterfaceMethod
 */
#[CoversClass(MetricExporterFactory::class)]
class MetricExporterFactoryTest extends TestCase
{
    use TestState;

    private TransportFactoryInterface $transportFactory;
    private TransportInterface $transport;

    #[\Override]
    public function setUp(): void
    {
        $this->transportFactory = $this->createMock(TransportFactoryInterface::class);
        $this->transport = $this->createMock(TransportInterface::class);
    }

    /**
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.62.0/specification/configuration/sdk-environment-variables.md#enum
     */
    public function test_unknown_protocol_uses_default(): void
    {
        Logging::disable();
        $this->setEnvironmentVariable(Variables::OTEL_EXPORTER_OTLP_PROTOCOL, 'foo');
        // @phpstan-ignore-next-line
        $this->transportFactory
            ->expects($this->once())
            ->method('create')
            ->with($this->anything(), 'application/x-protobuf')
            ->willReturn($this->transport);
        // @phpstan-ignore-next-line
        $this->transport->method('contentType')->willReturn('application/x-protobuf');

        (new MetricExporterFactory($this->transportFactory))->create();
    }

    /**
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.62.0/specification/metrics/sdk_exporters/otlp.md#additional-environment-variable-configuration
     */
    #[DataProvider('temporalityProvider')]
    public function test_create_with_temporality(array $env, string $instrumentType, string $expected): void
    {
        // @phpstan-ignore-next-line
        $this->transportFactory->method('create')->willReturn($this->transport);
        // @phpstan-ignore-next-line
        $this->transport->method('contentType')->willReturn('application/json');

        Logging::disable();
        foreach ($env as $k => $v) {
            $this->setEnvironmentVariable($k, $v);
        }
        $factory = new MetricExporterFactory($this->transportFactory);
        $exporter = $factory->create();
        $metric = $this->createStub(MetricMetadataInterface::class);
        $metric->method('instrumentType')->willReturn($instrumentType);

        $this->assertInstanceOf(AggregationTemporalitySelectorInterface::class, $exporter);
        $this->assertSame($expected, $exporter->temporality($metric));
    }

    public static function temporalityProvider(): array
    {
        return [
            'default' => [
                [],
                InstrumentType::COUNTER,
                Temporality::CUMULATIVE,
            ],
            'cumulative' => [
                [
                    'OTEL_EXPORTER_OTLP_METRICS_TEMPORALITY_PREFERENCE' => 'cumulative',
                ],
                InstrumentType::COUNTER,
                Temporality::CUMULATIVE,
            ],
            'delta counter' => [
                [
                    'OTEL_EXPORTER_OTLP_METRICS_TEMPORALITY_PREFERENCE' => 'delta',
                ],
                InstrumentType::COUNTER,
                Temporality::DELTA,
            ],
            'delta up-down counter' => [
                [
                    'OTEL_EXPORTER_OTLP_METRICS_TEMPORALITY_PREFERENCE' => 'delta',
                ],
                InstrumentType::UP_DOWN_COUNTER,
                Temporality::CUMULATIVE,
            ],
            'low memory counter' => [
                [
                    'OTEL_EXPORTER_OTLP_METRICS_TEMPORALITY_PREFERENCE' => 'lowmemory',
                ],
                InstrumentType::COUNTER,
                Temporality::DELTA,
            ],
            'low memory asynchronous counter' => [
                [
                    'OTEL_EXPORTER_OTLP_METRICS_TEMPORALITY_PREFERENCE' => 'lowmemory',
                ],
                InstrumentType::ASYNCHRONOUS_COUNTER,
                Temporality::CUMULATIVE,
            ],
            'unknown' => [
                [
                    'OTEL_EXPORTER_OTLP_METRICS_TEMPORALITY_PREFERENCE' => 'foo',
                ],
                InstrumentType::COUNTER,
                Temporality::CUMULATIVE,
            ],
            'CuMuLaTiVe (mixed case)' => [
                [
                    'OTEL_EXPORTER_OTLP_METRICS_TEMPORALITY_PREFERENCE' => 'CuMuLaTiVe',
                ],
                InstrumentType::COUNTER,
                Temporality::CUMULATIVE,
            ],
        ];
    }

    /**
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.62.0/specification/protocol/exporter.md#configuration-options
     */
    #[DataProvider('configProvider')]
    public function test_create(array $env, string $endpoint, string $protocol, string $compression, array $headerKeys = [], array $expectedValues = []): void
    {
        Logging::disable();
        foreach ($env as $k => $v) {
            $this->setEnvironmentVariable($k, $v);
        }
        $factory = new MetricExporterFactory($this->transportFactory);
        // @phpstan-ignore-next-line
        $this->transportFactory
            ->expects($this->once())
            ->method('create')
            ->with(
                $this->equalTo($endpoint),
                $this->equalTo($protocol),
                $this->callback(function ($headers) use ($headerKeys, $expectedValues) {
                    $this->assertEqualsCanonicalizing($headerKeys, array_keys($headers));
                    foreach ($expectedValues as $key => $value) {
                        $this->assertSame($value, $headers[$key]);
                    }

                    return true;
                }),
                $this->equalTo($compression)
            )
            ->willReturn($this->transport);
        // @phpstan-ignore-next-line
        $this->transport->method('contentType')->willReturn($protocol);

        $factory->create();
    }

    public static function configProvider(): array
    {
        $defaultHeaderKeys = ['User-Agent'];

        return [
            'signal-specific endpoint (gRPC) has path appended' => [
                'env' => [
                    Variables::OTEL_EXPORTER_OTLP_METRICS_PROTOCOL => KnownValues::VALUE_GRPC,
                    Variables::OTEL_EXPORTER_OTLP_METRICS_ENDPOINT => 'http://collector:4317',
                ],
                'endpoint' => 'http://collector:4317/opentelemetry.proto.collector.metrics.v1.MetricsService/Export',
                'protocol' => 'application/x-protobuf',
                'compression' => 'none',
                'headerKeys' => $defaultHeaderKeys,
            ],
            'signal-specific endpoint (gRPC) with trailing slash has path appended' => [
                'env' => [
                    Variables::OTEL_EXPORTER_OTLP_METRICS_PROTOCOL => KnownValues::VALUE_GRPC,
                    Variables::OTEL_EXPORTER_OTLP_METRICS_ENDPOINT => 'http://collector:4317/',
                ],
                'endpoint' => 'http://collector:4317/opentelemetry.proto.collector.metrics.v1.MetricsService/Export',
                'protocol' => 'application/x-protobuf',
                'compression' => 'none',
                'headerKeys' => $defaultHeaderKeys,
            ],
            'signal-specific endpoint (gRPC) is kept as-is if path is present (backwards compatibility)' => [
                'env' => [
                    Variables::OTEL_EXPORTER_OTLP_METRICS_PROTOCOL => KnownValues::VALUE_GRPC,
                    Variables::OTEL_EXPORTER_OTLP_METRICS_ENDPOINT => 'http://collector:4317/service/method',
                ],
                'endpoint' => 'http://collector:4317/service/method',
                'protocol' => 'application/x-protobuf',
                'compression' => 'none',
                'headerKeys' => $defaultHeaderKeys,
            ],
            'endpoint has path appended' => [
                'env' => [
                    Variables::OTEL_EXPORTER_OTLP_METRICS_PROTOCOL => KnownValues::VALUE_GRPC,
                    Variables::OTEL_EXPORTER_OTLP_ENDPOINT => 'http://collector:4317',
                ],
                'endpoint' => 'http://collector:4317/opentelemetry.proto.collector.metrics.v1.MetricsService/Export',
                'protocol' => 'application/x-protobuf',
                'compression' => 'none',
                'headerKeys' => $defaultHeaderKeys,
            ],
            'protocol' => [
                'env' => [
                    Variables::OTEL_EXPORTER_OTLP_PROTOCOL => KnownValues::VALUE_HTTP_NDJSON,
                ],
                'endpoint' => 'http://localhost:4318/v1/metrics',
                'protocol' => 'application/x-ndjson',
                'compression' => 'none',
                'headerKeys' => $defaultHeaderKeys,
            ],
            'unknown signal-specific protocol falls back to general protocol' => [
                'env' => [
                    Variables::OTEL_EXPORTER_OTLP_PROTOCOL => KnownValues::VALUE_GRPC,
                    Variables::OTEL_EXPORTER_OTLP_METRICS_PROTOCOL => 'bogus',
                    Variables::OTEL_EXPORTER_OTLP_ENDPOINT => 'http://collector:4317',
                ],
                'endpoint' => 'http://collector:4317/opentelemetry.proto.collector.metrics.v1.MetricsService/Export',
                'protocol' => 'application/x-protobuf',
                'compression' => 'none',
                'headerKeys' => $defaultHeaderKeys,
            ],
            'signal-specific protocol' => [
                'env' => [
                    Variables::OTEL_EXPORTER_OTLP_PROTOCOL => KnownValues::VALUE_HTTP_JSON,
                ],
                'endpoint' => 'http://localhost:4318/v1/metrics',
                'protocol' => 'application/json',
                'compression' => 'none',
                'headerKeys' => $defaultHeaderKeys,
            ],
            'defaults' => [
                'env' => [],
                'endpoint' => 'http://localhost:4318/v1/metrics',
                'protocol' => 'application/x-protobuf',
                'compression' => 'none',
                'headerKeys' => $defaultHeaderKeys,
            ],
            'compression' => [
                'env' => [
                    Variables::OTEL_EXPORTER_OTLP_COMPRESSION => 'gzip',
                ],
                'endpoint' => 'http://localhost:4318/v1/metrics',
                'protocol' => 'application/x-protobuf',
                'compression' => 'gzip',
                'headerKeys' => $defaultHeaderKeys,
            ],
            'signal-specific compression' => [
                'env' => [
                    Variables::OTEL_EXPORTER_OTLP_METRICS_COMPRESSION => 'gzip',
                ],
                'endpoint' => 'http://localhost:4318/v1/metrics',
                'protocol' => 'application/x-protobuf',
                'compression' => 'gzip',
                'headerKeys' => $defaultHeaderKeys,
            ],
            'unknown signal-specific compression falls back to general compression' => [
                'env' => [
                    Variables::OTEL_EXPORTER_OTLP_COMPRESSION => 'gzip',
                    Variables::OTEL_EXPORTER_OTLP_METRICS_COMPRESSION => 'bogus',
                ],
                'endpoint' => 'http://localhost:4318/v1/metrics',
                'protocol' => 'application/x-protobuf',
                'compression' => 'gzip',
                'headerKeys' => $defaultHeaderKeys,
            ],
            'headers' => [
                'env' => [
                    Variables::OTEL_EXPORTER_OTLP_HEADERS => 'key1=foo,key2=bar',
                ],
                'endpoint' => 'http://localhost:4318/v1/metrics',
                'protocol' => 'application/x-protobuf',
                'compression' => 'none',
                'headerKeys' => array_merge($defaultHeaderKeys, ['key1', 'key2']),
            ],
            'signal-specific headers' => [
                'env' => [
                    Variables::OTEL_EXPORTER_OTLP_METRICS_HEADERS => 'key3=foo,key4=bar',
                ],
                'endpoint' => 'http://localhost:4318/v1/metrics',
                'protocol' => 'application/x-protobuf',
                'compression' => 'none',
                'headerKeys' => array_merge($defaultHeaderKeys, ['key3', 'key4']),
                'expectedValues' => [
                    'key3' => 'foo',
                    'key4' => 'bar',
                ],
            ],
            'url-encoded headers' => [
                'env' => [
                    Variables::OTEL_EXPORTER_OTLP_HEADERS => 'Authorization=Basic%20AAA',
                ],
                'endpoint' => 'http://localhost:4318/v1/metrics',
                'protocol' => 'application/x-protobuf',
                'compression' => 'none',
                'headerKeys' => array_merge($defaultHeaderKeys, ['Authorization']),
                'expectedValues' => [
                    'Authorization' => 'Basic AAA',
                ],
            ],
        ];
    }

    /**
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.62.0/specification/configuration/sdk-environment-variables.md#numeric
     */
    #[DataProvider('timeoutProvider')]
    public function test_timeout(array $env, float $timeout): void
    {
        Logging::disable();
        foreach ($env as $k => $v) {
            $this->setEnvironmentVariable($k, $v);
        }
        // @phpstan-ignore-next-line
        $this->transportFactory
            ->expects($this->once())
            ->method('create')
            ->with($this->anything(), $this->anything(), $this->anything(), $this->anything(), $this->identicalTo($timeout))
            ->willReturn($this->transport);
        // @phpstan-ignore-next-line
        $this->transport->method('contentType')->willReturn('application/x-protobuf');

        (new MetricExporterFactory($this->transportFactory))->create();
    }

    public static function timeoutProvider(): array
    {
        return [
            'default' => [[], 10.0],
            'general' => [[Variables::OTEL_EXPORTER_OTLP_TIMEOUT => '2000'], 2.0],
            'signal-specific' => [[Variables::OTEL_EXPORTER_OTLP_METRICS_TIMEOUT => '3000', Variables::OTEL_EXPORTER_OTLP_TIMEOUT => '2000'], 3.0],
            'invalid signal-specific falls back to general' => [[Variables::OTEL_EXPORTER_OTLP_METRICS_TIMEOUT => 'abc', Variables::OTEL_EXPORTER_OTLP_TIMEOUT => '2000'], 2.0],
            'negative signal-specific falls back to general' => [[Variables::OTEL_EXPORTER_OTLP_METRICS_TIMEOUT => '-1', Variables::OTEL_EXPORTER_OTLP_TIMEOUT => '2000'], 2.0],
            'zero means no limit' => [[Variables::OTEL_EXPORTER_OTLP_TIMEOUT => '0'], 0.0],
        ];
    }
}
