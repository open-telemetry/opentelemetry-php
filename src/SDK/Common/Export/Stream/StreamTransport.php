<?php

declare(strict_types=1);

namespace OpenTelemetry\SDK\Common\Export\Stream;

use BadMethodCallException;
use function dirname;
use ErrorException;
use function fflush;
use function fwrite;
use OpenTelemetry\SDK\Common\Export\TransportInterface;
use OpenTelemetry\SDK\Common\Future\CancellationInterface;
use OpenTelemetry\SDK\Common\Future\CompletedFuture;
use OpenTelemetry\SDK\Common\Future\ErrorFuture;
use OpenTelemetry\SDK\Common\Future\FutureInterface;
use function restore_error_handler;
use RuntimeException;
use function set_error_handler;
use function strlen;
use Throwable;

/**
 * @internal
 *
 * @template CONTENT_TYPE of string
 * @implements TransportInterface<CONTENT_TYPE>
 */
final class StreamTransport implements TransportInterface
{
    /**
     * @param resource|null $stream
     *
     * @param CONTENT_TYPE $contentType
     */
    public function __construct(
        private $stream,
        private readonly string $contentType,
    ) {
    }

    #[\Override]
    public function contentType(): string
    {
        return $this->contentType;
    }

    /**
     * Callers must call restore_error_handler() when the stream operation ends.
     */
    public static function installErrorHandler(): void
    {
        /** @var callable|null $previousHandler */
        $previousHandler = null;
        $previousHandler = set_error_handler(static function (int $errno, string $errstr, string $errfile, int $errline) use (&$previousHandler): bool {
            // A stream open and a write can overlap in different fibers, so either handler must cover both files.
            // Errors that are fatal by default always throw, so a failed write can't end the process.
            if (dirname($errfile) !== __DIR__ && $errno !== E_USER_ERROR && $errno !== E_RECOVERABLE_ERROR) {
                return $previousHandler !== null && $previousHandler($errno, $errstr, $errfile, $errline) !== false;
            }

            throw new ErrorException($errstr, 0, $errno, $errfile, $errline);
        });
    }

    #[\Override]
    public function send(string $payload, ?CancellationInterface $cancellation = null): FutureInterface
    {
        if (!$this->stream) {
            return new ErrorFuture(new BadMethodCallException('Transport closed'));
        }

        self::installErrorHandler();

        try {
            $bytesWritten = fwrite($this->stream, $payload);
        } catch (Throwable $e) {
            return new ErrorFuture($e);
        } finally {
            restore_error_handler();
        }

        if ($bytesWritten !== strlen($payload)) {
            return new ErrorFuture(new RuntimeException(sprintf('Write failure, wrote %d of %d bytes', $bytesWritten ?: 0, strlen($payload))));
        }

        return new CompletedFuture(null);
    }

    #[\Override]
    public function shutdown(?CancellationInterface $cancellation = null): bool
    {
        if (!$this->stream) {
            return false;
        }

        $flush = @fflush($this->stream);
        $this->stream = null;

        return $flush;
    }

    #[\Override]
    public function forceFlush(?CancellationInterface $cancellation = null): bool
    {
        if (!$this->stream) {
            return false;
        }

        return @fflush($this->stream);
    }
}
