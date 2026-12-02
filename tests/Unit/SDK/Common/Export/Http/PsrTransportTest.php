<?php

/** @noinspection PhpComposerExtensionStubsInspection */

declare(strict_types=1);

namespace OpenTelemetry\Tests\Unit\SDK\Common\Export\Http;

use Exception;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\HttpFactory;
use function gzdecode;
use function gzencode;
use function hrtime;
use InvalidArgumentException;
use Nyholm\Psr7\Request;
use Nyholm\Psr7\Response;
use OpenTelemetry\API\Behavior\Internal\Logging;
use OpenTelemetry\API\Behavior\Internal\LogWriter\LogWriterInterface;
use OpenTelemetry\API\Common\Time\Clock;
use OpenTelemetry\API\Common\Time\TestClock;
use OpenTelemetry\SDK\Common\Export\Http\PsrTransport;
use OpenTelemetry\SDK\Common\Export\Http\PsrTransportFactory;
use OpenTelemetry\SDK\Common\Export\Http\ResponseBodyTooLargeException;
use OpenTelemetry\Tests\TestState;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Client\NetworkExceptionInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Log\LogLevel;
use RuntimeException;
use function substr;
use Throwable;

#[CoversClass(PsrTransportFactory::class)]
#[CoversClass(PsrTransport::class)]
final class PsrTransportTest extends TestCase
{
    use TestState;

    /**
     * @var MockObject&ClientInterface
     */
    private MockObject $client;
    private PsrTransportFactory $factory;

    #[\Override]
    public function setUp(): void
    {
        $this->client = $this->createMock(ClientInterface::class);
        $this->factory = new PsrTransportFactory($this->client, new HttpFactory(), new HttpFactory());
    }

    public function test_invalid_endpoint_throws_exception(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->factory->create('localhost', 'text/plain');
    }

    public function test_send_propagates_body_and_content_type(): void
    {
        $this->client->expects($this->once())->method('sendRequest')->willReturnCallback(function (RequestInterface $request): ResponseInterface {
            $this->assertSame('abc', (string) $request->getBody());
            $this->assertSame('text/plain', $request->getHeaderLine('Content-Type'));

            return new Response();
        });
        $transport = $this->factory->create('http://localhost', 'text/plain');

        $transport->send('abc');
    }

    public function test_send_applies_compression(): void
    {
        $this->client->expects($this->once())->method('sendRequest')->willReturnCallback(function (RequestInterface $request): ResponseInterface {
            $this->assertSame('abc', gzdecode((string) $request->getBody()));
            $this->assertSame('gzip', $request->getHeaderLine('Content-Encoding'));

            return new Response();
        });
        $transport = $this->factory->create('http://localhost', 'text/plain', [], 'gzip');

        $transport->send('abc');
    }

    public function test_send_asks_for_an_identity_response(): void
    {
        $this->client->expects($this->once())->method('sendRequest')->willReturnCallback(function (RequestInterface $request): ResponseInterface {
            $this->assertSame(['identity'], $request->getHeader('Accept-Encoding'));

            return new Response();
        });
        $transport = $this->factory->create('http://localhost', 'text/plain');

        $transport->send('abc')->await();
    }

    public function test_send_keeps_configured_accept_encoding(): void
    {
        $this->client->expects($this->once())->method('sendRequest')->willReturnCallback(function (RequestInterface $request): ResponseInterface {
            $this->assertSame(['gzip'], $request->getHeader('Accept-Encoding'));

            return new Response();
        });
        $transport = $this->factory->create('http://localhost', 'text/plain', ['accept-encoding' => 'gzip']);

        $transport->send('abc')->await();
    }

    #[DataProvider('blankAcceptEncodings')]
    public function test_send_replaces_a_blank_accept_encoding(string $value): void
    {
        $this->client->expects($this->once())->method('sendRequest')->willReturnCallback(function (RequestInterface $request): ResponseInterface {
            $this->assertSame(['identity'], $request->getHeader('Accept-Encoding'));

            return new Response();
        });
        $transport = $this->factory->create('http://localhost', 'text/plain', ['ACCEPT-ENCODING' => $value]);

        $transport->send('abc')->await();
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function blankAcceptEncodings(): iterable
    {
        yield 'empty' => [''];
        yield 'whitespace' => [' '];
    }

    public function test_send_sets_headers(): void
    {
        $this->client->expects($this->once())->method('sendRequest')->willReturnCallback(function (RequestInterface $request): ResponseInterface {
            $this->assertSame('bar', $request->getHeaderLine('x-foo'));

            return new Response();
        });
        $transport = $this->factory->create('http://localhost', 'text/plain', ['x-foo' => 'bar']);

        $transport->send('abc');
    }

    public function test_send_returns_response_body(): void
    {
        $this->client->expects($this->once())->method('sendRequest')->willReturn(new Response(200, [], 'abc'));
        $transport = $this->factory->create('http://localhost', 'text/plain');

        $this->assertSame('abc', $transport->send('')->await());
    }

    public function test_send_returns_no_payload_for_an_empty_response_body(): void
    {
        $this->client->expects($this->once())->method('sendRequest')->willReturn(new Response(204));
        $transport = $this->factory->create('http://localhost', 'application/json');

        $this->assertNull($transport->send('')->await());
    }

    public function test_send_decodes_response_body(): void
    {
        $this->client->expects($this->once())->method('sendRequest')->willReturn(new Response(200, ['Content-Encoding' => 'gzip'], gzencode('abc')));
        $transport = $this->factory->create('http://localhost', 'text/plain');

        $this->assertSame('abc', $transport->send('')->await());
    }

    /**
     * @see https://github.com/open-telemetry/opentelemetry-proto/blob/v1.11.1/docs/specification.md#otlphttp-response
     */
    public function test_send_response_body_at_limit_is_returned(): void
    {
        $this->client->expects($this->once())->method('sendRequest')->willReturn(new Response(200, [], str_repeat('a', PsrTransport::DEFAULT_MAX_RESPONSE_BODY_SIZE)));
        $transport = $this->factory->create('http://localhost', 'text/plain');

        $this->assertSame(PsrTransport::DEFAULT_MAX_RESPONSE_BODY_SIZE, strlen($transport->send('')->await()));
    }

    /**
     * @see https://github.com/open-telemetry/opentelemetry-proto/blob/v1.11.1/docs/specification.md#otlphttp-response
     */
    public function test_send_response_body_over_limit_returns_error_without_retry(): void
    {
        $this->expectDiscardedResponseWarning();
        $this->client->expects($this->once())->method('sendRequest')->willReturn(new Response(200, [], str_repeat('a', PsrTransport::DEFAULT_MAX_RESPONSE_BODY_SIZE + 1)));
        $transport = $this->factory->create('http://localhost', 'text/plain', [], null, 10, 3);

        $this->expectException(ResponseBodyTooLargeException::class);
        $transport->send('')->await();
    }

    /**
     * @see https://github.com/open-telemetry/opentelemetry-proto/blob/v1.11.1/docs/specification.md#otlphttp-response
     */
    public function test_send_response_body_over_limit_after_decompression_returns_error(): void
    {
        $this->expectDiscardedResponseWarning();
        $body = gzencode(str_repeat('a', PsrTransport::DEFAULT_MAX_RESPONSE_BODY_SIZE + 1));
        $this->assertLessThan(PsrTransport::DEFAULT_MAX_RESPONSE_BODY_SIZE, strlen($body));
        $this->client->expects($this->once())->method('sendRequest')->willReturn(new Response(200, ['Content-Encoding' => 'gzip'], $body));
        $transport = $this->factory->create('http://localhost', 'text/plain');

        $this->expectException(ResponseBodyTooLargeException::class);
        $transport->send('')->await();
    }

    private function expectDiscardedResponseWarning(): void
    {
        $logWriter = $this->createMock(LogWriterInterface::class);
        $logWriter->expects($this->once())->method('write')->with(
            LogLevel::WARNING,
            $this->stringContains('discarded'),
            $this->callback(fn (array $context): bool => $context['limit'] === PsrTransport::DEFAULT_MAX_RESPONSE_BODY_SIZE && isset($context['status_code'])),
        );
        Logging::setLogWriter($logWriter);
    }

    /**
     * @see https://github.com/open-telemetry/opentelemetry-proto/blob/v1.11.1/docs/specification.md#otlphttp-response
     */
    #[DataProvider('oversizedBodies')]
    public function test_send_oversized_error_response_is_not_retried(callable $createResponse): void
    {
        $this->expectDiscardedResponseWarning();
        $this->client->expects($this->once())->method('sendRequest')->willReturn($createResponse());
        $transport = $this->factory->create('http://localhost', 'text/plain', [], null, 10, 3);

        $this->expectException(ResponseBodyTooLargeException::class);
        $transport->send('')->await();
    }

    public static function oversizedBodies(): iterable
    {
        $limit = PsrTransport::DEFAULT_MAX_RESPONSE_BODY_SIZE;

        yield '503' => [static fn () => new Response(503, [], str_repeat('a', $limit + 1))];
        yield '403' => [static fn () => new Response(403, [], str_repeat('a', $limit + 1))];
        yield '500' => [static fn () => new Response(500, [], str_repeat('a', $limit + 1))];
        yield '429 compressed' => [static fn () => new Response(429, ['Content-Encoding' => 'gzip'], gzencode(str_repeat('a', $limit + 1)))];
    }

    public function test_max_response_body_size_must_be_positive(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new PsrTransport($this->client, new HttpFactory(), new HttpFactory(), 'http://localhost', 'text/plain', [], [], 10, 0, 0);
    }

    public function test_send_error_response_with_unreadable_body_keeps_status_error(): void
    {
        $this->client->expects($this->once())->method('sendRequest')->willReturn(new Response(403, ['Content-Encoding' => 'invalid'], 'foo'));
        $transport = $this->factory->create('http://localhost', 'text/plain');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionCode(403);
        $transport->send('')->await();
    }

    #[DataProvider('undecodableBodies')]
    public function test_send_ignores_undecodable_body_of_successful_response(array $headers, string $body): void
    {
        $logWriter = $this->createMock(LogWriterInterface::class);
        $logWriter->expects($this->once())->method('write')->with(
            LogLevel::WARNING,
            $this->stringContains('ignored'),
            $this->anything(),
        );
        Logging::setLogWriter($logWriter);
        $this->client->expects($this->once())->method('sendRequest')->willReturn(new Response(200, $headers, $body));
        $transport = $this->factory->create('http://localhost', 'text/plain');

        $this->assertNull($transport->send('')->await());
    }

    public function test_send_warns_once_for_each_reason_a_body_is_ignored(): void
    {
        Logging::setLogLevel(LogLevel::DEBUG);
        $levels = [];
        $logWriter = $this->createMock(LogWriterInterface::class);
        $logWriter->expects($this->exactly(4))->method('write')->willReturnCallback(
            function (string $level) use (&$levels): void {
                $levels[] = $level;
            },
        );
        Logging::setLogWriter($logWriter);
        $this->client->expects($this->exactly(4))->method('sendRequest')->willReturnOnConsecutiveCalls(
            new Response(200, ['Content-Encoding' => 'br'], 'foo'),
            new Response(200, ['Content-Encoding' => 'br'], 'foo'),
            new Response(200, ['Content-Encoding' => 'zstd'], 'foo'),
            new Response(200, ['Content-Encoding' => 'br'], 'foo'),
        );
        $transport = $this->factory->create('http://localhost', 'text/plain');

        for ($i = 0; $i < 4; $i++) {
            $transport->send('')->await();
        }

        $this->assertSame([LogLevel::WARNING, LogLevel::DEBUG, LogLevel::WARNING, LogLevel::DEBUG], $levels);
    }

    /**
     * @return iterable<string, array{array<string, string>, string}>
     */
    public static function undecodableBodies(): iterable
    {
        yield 'unknown encoding' => [['Content-Encoding' => 'invalid'], 'foo'];
        yield 'deflate' => [['Content-Encoding' => 'deflate'], 'foo'];
        yield 'invalid gzip' => [['Content-Encoding' => 'gzip'], 'foo'];
        yield 'truncated gzip' => [['Content-Encoding' => 'gzip'], substr(gzencode('abc'), 0, -4)];
    }

    public function test_send_decodes_x_gzip_response_body(): void
    {
        $this->client->expects($this->once())->method('sendRequest')->willReturn(new Response(200, ['Content-Encoding' => 'X-Gzip'], gzencode('abc')));
        $transport = $this->factory->create('http://localhost', 'text/plain');

        $this->assertSame('abc', $transport->send('')->await());
    }

    public function test_send_status_code4xx_returns_error(): void
    {
        $this->client->expects($this->once())->method('sendRequest')->willReturn(new Response(403));
        $transport = $this->factory->create('http://localhost', 'text/plain');

        $response = $transport->send('');

        $this->expectException(Exception::class);
        $response->await();
    }

    public function test_send_status_code5xx_retries(): void
    {
        $this->client->expects($this->exactly(2))->method('sendRequest')->willReturnOnConsecutiveCalls(
            new Response(503),
            new Response(200, [], 'abc')
        );
        $transport = $this->factory->create('http://localhost', 'text/plain', [], null, 10., 1);

        $this->assertSame('abc', $transport->send('')->await());
    }

    public function test_send_returns_error_if_retry_limit_exceeded(): void
    {
        $this->client->expects($this->once())->method('sendRequest')->willReturn(new Response(503));
        $transport = $this->factory->create('http://localhost', 'text/plain', [], null, 10., 100, 0);

        $response = $transport->send('');

        $this->expectException(Exception::class);
        $this->expectExceptionMessage('retry limit');
        $response->await();
    }

    public function test_send_number_of_retries(): void
    {
        $this->client->expects($this->exactly(4))->method('sendRequest')->willReturn(new Response(503));
        $transport = $this->factory->create('http://localhost', 'text/plain', [], null, 10., 100, 3);

        $response = $transport->send('');

        $this->expectException(Exception::class);
        $this->expectExceptionMessage('retry limit');
        $response->await();
    }

    public function test_send_retry_network_exception_returns_error(): void
    {
        $e = new class('network error') extends Exception implements NetworkExceptionInterface {
            #[\Override]
            public function getRequest(): RequestInterface
            {
                return new Request('GET', 'http://localhost');
            }
        };
        $this->client->expects($this->exactly(4))->method('sendRequest')->willThrowException($e);
        $transport = $this->factory->create('http://localhost', 'text/plain', [], null, 10., 100, 3);

        $response = $transport->send('');

        try {
            $response->await();
        } catch (Exception $e) {
            $this->assertStringContainsString('retry limit', $e->getMessage());
            $this->assertNotNull($e->getPrevious());
            $this->assertSame('network error', $e->getPrevious()->getMessage());
        }
    }

    /**
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.63.0/specification/protocol/exporter.md#retry
     */
    public function test_send_does_not_wait_for_a_retry_after_beyond_the_timeout(): void
    {
        Clock::setDefault(new TestClock());
        $this->client->expects($this->once())->method('sendRequest')->willReturn(new Response(503, ['Retry-After' => '5']));
        $transport = $this->factory->create('http://localhost', 'text/plain', [], null, 1., 100, 3);

        $start = hrtime(true);
        $response = $transport->send('');
        $this->assertLessThan(2_000_000_000, hrtime(true) - $start);

        $error = $response->catch(static fn (Throwable $e) => $e)->await();
        $this->assertInstanceOf(RuntimeException::class, $error);
        $this->assertStringContainsString('timeout', $error->getMessage());
        $this->assertSame(503, $error->getPrevious()?->getCode());
    }

    /**
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.63.0/specification/protocol/exporter.md#retry
     */
    public function test_send_stops_retrying_when_the_timeout_runs_out(): void
    {
        $clock = new TestClock();
        Clock::setDefault($clock);
        $timedOut = new ConnectException('Operation timed out', new Request('POST', 'http://localhost'));
        $this->client->expects($this->exactly(3))->method('sendRequest')->willReturnCallback(static function () use ($clock, $timedOut): never {
            $clock->advanceSeconds(4);

            throw $timedOut;
        });
        $transport = $this->factory->create('http://localhost', 'text/plain', [], null, 10., 1, 3);
        // The timeout starts with the export, not with the transport.
        $clock->advanceSeconds(60);

        $error = $transport->send('')->catch(static fn (Throwable $e) => $e)->await();

        $this->assertInstanceOf(RuntimeException::class, $error);
        $this->assertStringContainsString('timeout', $error->getMessage());
        $this->assertSame($timedOut, $error->getPrevious());
    }

    public function test_send_retries_without_a_time_limit_when_the_timeout_is_zero(): void
    {
        $clock = new TestClock();
        Clock::setDefault($clock);
        $this->client->expects($this->exactly(4))->method('sendRequest')->willReturnCallback(static function () use ($clock): ResponseInterface {
            $clock->advanceSeconds(4);

            return new Response(503);
        });
        $transport = $this->factory->create('http://localhost', 'text/plain', [], null, 0., 1, 3);

        $response = $transport->send('');

        $this->expectException(Exception::class);
        $this->expectExceptionMessage('retry limit');
        $response->await();
    }

    public function test_send_exception_returns_error(): void
    {
        $this->client->expects($this->once())->method('sendRequest')->willThrowException(new Exception());
        $transport = $this->factory->create('http://localhost', 'text/plain');

        $response = $transport->send('');

        $this->expectException(Exception::class);
        $response->await();
    }

    public function test_shutdown_returns_true(): void
    {
        $transport = $this->factory->create('http://localhost', 'text/plain');

        $this->assertTrue($transport->shutdown());
    }

    public function test_force_flush_returns_true(): void
    {
        $transport = $this->factory->create('http://localhost', 'text/plain');

        $this->assertTrue($transport->forceFlush());
    }

    public function test_send_closed_returns_error(): void
    {
        $transport = $this->factory->create('http://localhost', 'text/plain');
        $transport->shutdown();

        $response = $transport->send('');

        $this->expectException(Exception::class);
        $response->await();
    }

    public function test_shutdown_closed_returns_false(): void
    {
        $transport = $this->factory->create('http://localhost', 'text/plain');
        $transport->shutdown();

        $this->assertFalse($transport->shutdown());
    }

    public function test_force_flush_closed_returns_false(): void
    {
        $transport = $this->factory->create('http://localhost', 'text/plain');
        $transport->shutdown();

        $this->assertFalse($transport->forceFlush());
    }
}
