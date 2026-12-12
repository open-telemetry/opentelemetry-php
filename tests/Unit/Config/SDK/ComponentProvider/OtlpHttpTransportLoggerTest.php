<?php

declare(strict_types=1);

namespace OpenTelemetry\Tests\Unit\Config\SDK\ComponentProvider;

use InvalidArgumentException;
use OpenTelemetry\API\Behavior\Internal\Logging;
use OpenTelemetry\API\Behavior\Internal\LogWriter\LogWriterInterface;
use OpenTelemetry\API\Configuration\Config\ComponentProvider;
use OpenTelemetry\API\Configuration\Context;
use OpenTelemetry\Config\SDK\ComponentProvider\Logs\LogRecordExporterOtlpHttp;
use OpenTelemetry\Config\SDK\ComponentProvider\Metrics\MetricExporterOtlpHttp;
use OpenTelemetry\Config\SDK\ComponentProvider\Trace\SpanExporterOtlpHttp;
use OpenTelemetry\Contrib\Otlp\OtlpHttpTransportFactory;
use OpenTelemetry\SDK\Common\Export\Stream\StreamTransport;
use OpenTelemetry\SDK\Common\Export\TransportFactoryInterface;
use OpenTelemetry\SDK\Common\Export\TransportInterface;
use OpenTelemetry\SDK\Common\Http\Psr\Client\Discovery;
use OpenTelemetry\SDK\Common\Http\Psr\Client\Discovery\DiscoveryInterface;
use OpenTelemetry\SDK\Registry;
use OpenTelemetry\Tests\TestState;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Client\ClientInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;

#[CoversClass(SpanExporterOtlpHttp::class)]
#[CoversClass(MetricExporterOtlpHttp::class)]
#[CoversClass(LogRecordExporterOtlpHttp::class)]
final class OtlpHttpTransportLoggerTest extends TestCase
{
    use TestState;

    #[\Override]
    public function setUp(): void
    {
        CountingTransportFactory::$created = 0;
    }

    #[\Override]
    public function tearDown(): void
    {
        Registry::registerTransportFactory('http', OtlpHttpTransportFactory::class, true);
    }

    #[DataProvider('providerProvider')]
    public function test_transport_logs_to_context_logger(ComponentProvider $provider): void
    {
        Registry::registerTransportFactory('http', OtlpHttpTransportFactory::class, true);
        $discoverer = $this->createMock(DiscoveryInterface::class);
        $discoverer->method('available')->willReturn(true);
        $discoverer->method('create')->willReturnCallback(
            fn (array $options): ClientInterface => isset($options['cafile'])
                ? throw new InvalidArgumentException('unsupported option')
                : $this->createStub(ClientInterface::class),
        );
        Discovery::setDiscoverers([$discoverer]);

        $globalWriter = $this->createMock(LogWriterInterface::class);
        $globalWriter->expects($this->never())->method('write');
        Logging::setLogWriter($globalWriter);

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('log')->with(
            LogLevel::WARNING,
            $this->stringContains('HTTP client rejected TLS options'),
            $this->anything(),
        );

        $provider->createPlugin(self::properties(), new Context(logger: $logger));
    }

    #[DataProvider('providerProvider')]
    public function test_custom_http_transport_factory_is_used(ComponentProvider $provider): void
    {
        Registry::registerTransportFactory('http', CountingTransportFactory::class, true);

        $provider->createPlugin(self::properties(), new Context());

        $this->assertSame(1, CountingTransportFactory::$created);
    }

    public static function providerProvider(): iterable
    {
        yield 'span' => [new SpanExporterOtlpHttp()];
        yield 'metric' => [new MetricExporterOtlpHttp()];
        yield 'logs' => [new LogRecordExporterOtlpHttp()];
    }

    private static function properties(): array
    {
        return [
            'endpoint' => 'http://localhost:4318',
            'tls' => [
                'ca_file' => '/ca.pem',
                'cert_file' => null,
                'key_file' => null,
            ],
            'headers' => [],
            'headers_list' => null,
            'compression' => null,
            'timeout' => 10000,
            'encoding' => 'protobuf',
            'temporality_preference' => 'cumulative',
            'default_histogram_aggregation' => 'explicit_bucket_histogram',
        ];
    }
}

final class CountingTransportFactory implements TransportFactoryInterface
{
    public static int $created = 0;

    #[\Override]
    public function create(
        string $endpoint,
        string $contentType,
        array $headers = [],
        $compression = null,
        float $timeout = 10.,
        int $retryDelay = 100,
        int $maxRetries = 3,
        ?string $cacert = null,
        ?string $cert = null,
        ?string $key = null,
    ): TransportInterface {
        self::$created++;

        return new StreamTransport(fopen('php://memory', 'ab'), $contentType);
    }
}
