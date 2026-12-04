<?php

declare(strict_types=1);

namespace OpenTelemetry\Tests\Unit\Contrib\Otlp;

use GuzzleHttp\Psr7\Response;
use InvalidArgumentException;
use OpenTelemetry\API\Behavior\Internal\Logging;
use OpenTelemetry\API\Behavior\Internal\LogWriter\LogWriterInterface;
use OpenTelemetry\Contrib\Otlp\OtlpHttpTransportFactory;
use OpenTelemetry\SDK\Common\Export\Http\PsrTransport;
use OpenTelemetry\SDK\Common\Export\Http\PsrTransportFactory;
use OpenTelemetry\SDK\Common\Export\Http\ResponseBodyTooLargeException;
use OpenTelemetry\SDK\Common\Http\Psr\Client\Discovery;
use OpenTelemetry\SDK\Common\Http\Psr\Client\Discovery\DiscoveryInterface;
use OpenTelemetry\Tests\TestState;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Http\Client\ClientInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;
use function str_repeat;

#[CoversClass(OtlpHttpTransportFactory::class)]
class OtlpHttpTransportFactoryTest extends TestCase
{
    use TestState;

    private OtlpHttpTransportFactory $factory;
    private LogWriterInterface&MockObject $globalWriter;

    #[\Override]
    public function setUp(): void
    {
        $this->factory = new OtlpHttpTransportFactory();
        $this->globalWriter = $this->createMock(LogWriterInterface::class);
        Logging::setLogWriter($this->globalWriter);
    }

    public function test_factory_creates_psr_transport(): void
    {
        $transport = $this->factory->create('http://example.com', 'application/x-protobuf');
        $this->assertInstanceOf(PsrTransport::class, $transport);
    }

    public function test_with_logger_logs_factory_warning_to_injected_logger(): void
    {
        $this->discoverClient($this->createStub(ClientInterface::class), rejectTlsOptions: true);
        $this->globalWriter->expects($this->never())->method('write');
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('log')->with(
            LogLevel::WARNING,
            $this->stringContains('HTTP client rejected TLS options'),
            $this->callback(static fn (array $context): bool => $context['source'] === PsrTransportFactory::class),
        );

        $this->factory->withLogger($logger)->create('http://localhost:4318', 'application/x-protobuf', cacert: '/ca.pem');
    }

    public function test_with_logger_logs_transport_warning_to_injected_logger(): void
    {
        $this->discoverClient($this->oversizedResponseClient());
        $this->globalWriter->expects($this->never())->method('write');
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('log')->with(
            LogLevel::WARNING,
            $this->stringContains('discarded'),
            $this->callback(static fn (array $context): bool => $context['source'] === PsrTransport::class),
        );

        $transport = $this->factory->withLogger($logger)->create('http://localhost:4318', 'application/x-protobuf', maxRetries: 0);

        $this->expectException(ResponseBodyTooLargeException::class);
        $transport->send('')->await();
    }

    public function test_without_logger_writes_to_global_writer(): void
    {
        $this->discoverClient($this->createStub(ClientInterface::class), rejectTlsOptions: true);
        $this->globalWriter->expects($this->once())->method('write')->with(
            LogLevel::WARNING,
            $this->stringContains('HTTP client rejected TLS options'),
        );

        $this->factory->create('http://localhost:4318', 'application/x-protobuf', cacert: '/ca.pem');
    }

    public function test_with_logger_does_not_change_the_original_factory(): void
    {
        $this->discoverClient($this->createStub(ClientInterface::class), rejectTlsOptions: true);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->never())->method('log');
        $this->globalWriter->expects($this->once())->method('write')->with(
            LogLevel::WARNING,
            $this->stringContains('HTTP client rejected TLS options'),
        );

        $this->assertNotSame($this->factory, $this->factory->withLogger($logger));
        $this->factory->create('http://localhost:4318', 'application/x-protobuf', cacert: '/ca.pem');
    }

    private function discoverClient(ClientInterface $client, bool $rejectTlsOptions = false): void
    {
        $discoverer = $this->createMock(DiscoveryInterface::class);
        $discoverer->method('available')->willReturn(true);
        $discoverer->method('create')->willReturnCallback(
            static fn (array $options): ClientInterface => $rejectTlsOptions && isset($options['cafile'])
                ? throw new InvalidArgumentException('unsupported option')
                : $client,
        );
        Discovery::setDiscoverers([$discoverer]);
    }

    private function oversizedResponseClient(): ClientInterface
    {
        $client = $this->createMock(ClientInterface::class);
        $client->method('sendRequest')->willReturn(new Response(200, [], str_repeat('a', PsrTransport::DEFAULT_MAX_RESPONSE_BODY_SIZE + 1)));

        return $client;
    }
}
