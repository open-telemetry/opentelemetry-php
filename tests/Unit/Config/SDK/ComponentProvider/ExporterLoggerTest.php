<?php

declare(strict_types=1);

namespace OpenTelemetry\Tests\Unit\Config\SDK\ComponentProvider;

use OpenTelemetry\API\Behavior\Internal\Logging;
use OpenTelemetry\API\Behavior\Internal\LogWriter\LogWriterInterface;
use OpenTelemetry\API\Configuration\Config\ComponentProvider;
use OpenTelemetry\API\Configuration\Context;
use OpenTelemetry\Config\SDK\ComponentProvider\Logs\LogRecordExporterOtlpFile;
use OpenTelemetry\Config\SDK\ComponentProvider\Logs\LogRecordExporterOtlpGrpc;
use OpenTelemetry\Config\SDK\ComponentProvider\Logs\LogRecordExporterOtlpHttp;
use OpenTelemetry\Config\SDK\ComponentProvider\Metrics\MetricExporterConsole;
use OpenTelemetry\Config\SDK\ComponentProvider\Metrics\MetricExporterOtlpFile;
use OpenTelemetry\Config\SDK\ComponentProvider\Metrics\MetricExporterOtlpGrpc;
use OpenTelemetry\Config\SDK\ComponentProvider\Metrics\MetricExporterOtlpHttp;
use OpenTelemetry\Config\SDK\ComponentProvider\Trace\SpanExporterConsole;
use OpenTelemetry\Config\SDK\ComponentProvider\Trace\SpanExporterOtlpFile;
use OpenTelemetry\Config\SDK\ComponentProvider\Trace\SpanExporterOtlpGrpc;
use OpenTelemetry\Config\SDK\ComponentProvider\Trace\SpanExporterOtlpHttp;
use OpenTelemetry\Contrib\Grpc\GrpcTransportFactory;
use OpenTelemetry\Contrib\Otlp\OtlpHttpTransportFactory;
use OpenTelemetry\SDK\Common\Attribute\Attributes;
use OpenTelemetry\SDK\Common\Export\Stream\StreamTransportFactory;
use OpenTelemetry\SDK\Common\Export\TransportFactoryInterface;
use OpenTelemetry\SDK\Common\Export\TransportInterface;
use OpenTelemetry\SDK\Common\Future\CancellationInterface;
use OpenTelemetry\SDK\Common\Future\ErrorFuture;
use OpenTelemetry\SDK\Common\Future\FutureInterface;
use OpenTelemetry\SDK\Common\Instrumentation\InstrumentationScope;
use OpenTelemetry\SDK\Logs\LogRecordExporterInterface;
use OpenTelemetry\SDK\Metrics\Data\Metric;
use OpenTelemetry\SDK\Metrics\Data\NumberDataPoint;
use OpenTelemetry\SDK\Metrics\Data\Sum;
use OpenTelemetry\SDK\Metrics\Data\Temporality;
use OpenTelemetry\SDK\Metrics\MetricExporterInterface;
use OpenTelemetry\SDK\Registry;
use OpenTelemetry\SDK\Resource\ResourceInfoFactory;
use OpenTelemetry\SDK\Trace\SpanExporterInterface;
use OpenTelemetry\Tests\TestState;
use OpenTelemetry\Tests\Unit\SDK\Util\SpanData;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;
use RuntimeException;

#[CoversClass(SpanExporterConsole::class)]
#[CoversClass(SpanExporterOtlpFile::class)]
#[CoversClass(SpanExporterOtlpGrpc::class)]
#[CoversClass(SpanExporterOtlpHttp::class)]
#[CoversClass(MetricExporterConsole::class)]
#[CoversClass(MetricExporterOtlpFile::class)]
#[CoversClass(MetricExporterOtlpGrpc::class)]
#[CoversClass(MetricExporterOtlpHttp::class)]
#[CoversClass(LogRecordExporterOtlpFile::class)]
#[CoversClass(LogRecordExporterOtlpGrpc::class)]
#[CoversClass(LogRecordExporterOtlpHttp::class)]
final class ExporterLoggerTest extends TestCase
{
    use TestState;

    #[\Override]
    public function setUp(): void
    {
        foreach (['http', 'grpc', 'stream'] as $protocol) {
            Registry::registerTransportFactory($protocol, FailingTransportFactory::class, true);
        }
    }

    #[\Override]
    public function tearDown(): void
    {
        Registry::registerTransportFactory('http', OtlpHttpTransportFactory::class, true);
        Registry::registerTransportFactory('grpc', GrpcTransportFactory::class, true);
        Registry::registerTransportFactory('stream', StreamTransportFactory::class, true);
    }

    /**
     * @param ComponentProvider<SpanExporterInterface|MetricExporterInterface|LogRecordExporterInterface> $provider
     */
    #[DataProvider('providerProvider')]
    public function test_exporter_logs_to_context_logger(ComponentProvider $provider, iterable $batch, string $level, string $message): void
    {
        $globalWriter = $this->createMock(LogWriterInterface::class);
        $globalWriter->expects($this->never())->method('write');
        Logging::setLogWriter($globalWriter);

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('log')->with($level, $this->stringContains($message), $this->anything());

        $exporter = $provider->createPlugin(self::properties(), new Context(logger: $logger));
        $result = $exporter->export($batch);
        if ($result instanceof FutureInterface) {
            $result->await();
        }
    }

    public static function providerProvider(): iterable
    {
        $invalidUtf8 = "\xB1\x31";

        yield 'span console' => [new SpanExporterConsole(), [(new SpanData())->addAttribute('a', $invalidUtf8)], LogLevel::WARNING, 'Error converting span'];
        yield 'span otlp_file' => [new SpanExporterOtlpFile(), [], LogLevel::ERROR, 'Export failure'];
        yield 'span otlp_grpc' => [new SpanExporterOtlpGrpc(), [], LogLevel::ERROR, 'Export failure'];
        yield 'span otlp_http' => [new SpanExporterOtlpHttp(), [], LogLevel::ERROR, 'Export failure'];
        yield 'metric console' => [new MetricExporterConsole(), [new Metric(
            new InstrumentationScope('test', null, null, Attributes::create([])),
            ResourceInfoFactory::emptyResource(),
            $invalidUtf8,
            null,
            null,
            new Sum([new NumberDataPoint(1, Attributes::create([]), 0, 1)], Temporality::CUMULATIVE, true),
        )], LogLevel::WARNING, 'Error converting metrics'];
        yield 'metric otlp_file' => [new MetricExporterOtlpFile(), [], LogLevel::ERROR, 'Export failure'];
        yield 'metric otlp_grpc' => [new MetricExporterOtlpGrpc(), [], LogLevel::ERROR, 'Export failure'];
        yield 'metric otlp_http' => [new MetricExporterOtlpHttp(), [], LogLevel::ERROR, 'Export failure'];
        yield 'logs otlp_file' => [new LogRecordExporterOtlpFile(), [], LogLevel::ERROR, 'Export failure'];
        yield 'logs otlp_grpc' => [new LogRecordExporterOtlpGrpc(), [], LogLevel::ERROR, 'Export failure'];
        yield 'logs otlp_http' => [new LogRecordExporterOtlpHttp(), [], LogLevel::ERROR, 'Export failure'];
    }

    private static function properties(): array
    {
        return [
            'endpoint' => 'http://localhost:4318',
            'output_stream' => 'stdout',
            'tls' => [
                'ca_file' => null,
                'cert_file' => null,
                'key_file' => null,
                'insecure' => null,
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

/**
 * @internal
 */
final class FailingTransportFactory implements TransportFactoryInterface
{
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
        return new FailingTransport($contentType);
    }
}

/**
 * @internal
 * @template CONTENT_TYPE of string
 * @implements TransportInterface<CONTENT_TYPE>
 */
final class FailingTransport implements TransportInterface
{
    /**
     * @param CONTENT_TYPE $contentType
     */
    public function __construct(private readonly string $contentType)
    {
    }

    #[\Override]
    public function contentType(): string
    {
        return $this->contentType;
    }

    #[\Override]
    public function send(string $payload, ?CancellationInterface $cancellation = null): FutureInterface
    {
        return new ErrorFuture(new RuntimeException('send failed'));
    }

    #[\Override]
    public function shutdown(?CancellationInterface $cancellation = null): bool
    {
        return true;
    }

    #[\Override]
    public function forceFlush(?CancellationInterface $cancellation = null): bool
    {
        return true;
    }
}
