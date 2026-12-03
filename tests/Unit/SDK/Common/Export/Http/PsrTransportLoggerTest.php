<?php

declare(strict_types=1);

namespace OpenTelemetry\Tests\Unit\SDK\Common\Export\Http;

use GuzzleHttp\Psr7\HttpFactory;
use GuzzleHttp\Psr7\Response;
use InvalidArgumentException;
use OpenTelemetry\API\Behavior\Internal\Logging;
use OpenTelemetry\API\Behavior\Internal\LogWriter\LogWriterInterface;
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

#[CoversClass(PsrTransport::class)]
#[CoversClass(PsrTransportFactory::class)]
final class PsrTransportLoggerTest extends TestCase
{
    use TestState;

    private LogWriterInterface&MockObject $globalWriter;

    #[\Override]
    public function setUp(): void
    {
        $this->globalWriter = $this->createMock(LogWriterInterface::class);
        Logging::setLogWriter($this->globalWriter);
    }

    public function test_transport_logs_to_injected_logger(): void
    {
        $this->globalWriter->expects($this->never())->method('write');
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('log')->with(
            LogLevel::WARNING,
            $this->stringContains('discarded'),
            $this->callback(static fn (array $context): bool => $context['source'] === PsrTransport::class),
        );

        $transport = new PsrTransport(
            $this->oversizedResponseClient(),
            new HttpFactory(),
            new HttpFactory(),
            'http://localhost',
            'text/plain',
            [],
            [],
            100,
            0,
            logger: $logger,
        );

        $this->expectException(ResponseBodyTooLargeException::class);
        $transport->send('')->await();
    }

    public function test_factory_passes_logger_to_transport(): void
    {
        $this->globalWriter->expects($this->never())->method('write');
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('log')->with(
            LogLevel::WARNING,
            $this->stringContains('discarded'),
            $this->callback(static fn (array $context): bool => $context['source'] === PsrTransport::class),
        );

        $factory = new PsrTransportFactory($this->oversizedResponseClient(), new HttpFactory(), new HttpFactory(), $logger);
        $transport = $factory->create('http://localhost', 'text/plain', maxRetries: 0);

        $this->expectException(ResponseBodyTooLargeException::class);
        $transport->send('')->await();
    }

    public function test_factory_logs_to_injected_logger(): void
    {
        $this->globalWriter->expects($this->never())->method('write');
        $discoverer = $this->createMock(DiscoveryInterface::class);
        $discoverer->method('available')->willReturn(true);
        $discoverer->method('create')
            ->willReturnCallback(fn (array $options): ClientInterface => isset($options['cafile'])
                ? throw new InvalidArgumentException('unsupported option')
                : $this->createStub(ClientInterface::class));
        Discovery::setDiscoverers([$discoverer]);

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('log')->with(
            LogLevel::WARNING,
            $this->stringContains('unsupported option'),
            $this->callback(static fn (array $context): bool => $context['source'] === PsrTransportFactory::class),
        );

        (new PsrTransportFactory(logger: $logger))->create('http://localhost:4318', 'application/x-protobuf', cacert: '/ca.pem');
    }

    public function test_without_logger_writes_to_global_writer(): void
    {
        $this->globalWriter->expects($this->once())->method('write')->with(LogLevel::WARNING, $this->stringContains('discarded'));

        $factory = new PsrTransportFactory($this->oversizedResponseClient(), new HttpFactory(), new HttpFactory());
        $transport = $factory->create('http://localhost', 'text/plain', maxRetries: 0);

        $this->expectException(ResponseBodyTooLargeException::class);
        $transport->send('')->await();
    }

    private function oversizedResponseClient(): ClientInterface
    {
        $client = $this->createMock(ClientInterface::class);
        $client->method('sendRequest')->willReturn(new Response(200, [], str_repeat('a', PsrTransport::DEFAULT_MAX_RESPONSE_BODY_SIZE + 1)));

        return $client;
    }
}
