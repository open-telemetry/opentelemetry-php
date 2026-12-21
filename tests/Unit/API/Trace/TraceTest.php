<?php

declare(strict_types=1);

namespace OpenTelemetry\Tests\Unit\API\Trace;

use Exception;
use OpenTelemetry\API\Trace\NonRecordingSpan;
use OpenTelemetry\API\Trace\Span;
use OpenTelemetry\API\Trace\SpanContext;
use OpenTelemetry\API\Trace\SpanInterface;
use OpenTelemetry\API\Trace\StatusCode;
use function OpenTelemetry\API\Trace\trace;
use PHPUnit\Framework\Attributes\CoversFunction;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use stdClass;
use WeakReference;

#[CoversFunction('\OpenTelemetry\API\Trace\trace')]
final class TraceTest extends TestCase
{
    public function test_runs_with_provided_span(): void
    {
        $span = new NonRecordingSpan(SpanContext::getInvalid());

        trace($span, fn () => $this->assertSame($span, Span::getCurrent()));
    }

    public function test_restores_previous_span(): void
    {
        $span = new NonRecordingSpan(SpanContext::getInvalid());
        $scope = $span->activate();

        try {
            trace(Span::getInvalid(), fn () => null);

            $this->assertSame($span, Span::getCurrent());
        } finally {
            $scope->detach();
        }
    }

    public function test_returns_closure_result(): void
    {
        $this->assertSame(42, trace(Span::getInvalid(), fn () => 42));
    }

    public function test_provides_args_to_closure(): void
    {
        trace(Span::getInvalid(), fn ($a) => $this->assertSame(42, $a), [42]);
    }

    public function test_ends_span(): void
    {
        $span = $this->createMock(SpanInterface::class);
        $span->expects($this->once())->method('end');

        trace($span, fn () => null);
    }

    public function test_rethrows_exception(): void
    {
        $this->expectException(RuntimeException::class);

        trace(Span::getInvalid(), function (): never {
            throw new RuntimeException();
        });
    }

    public function test_records_exception(): void
    {
        $span = $this->createMock(SpanInterface::class);
        $span->expects($this->once())->method('setStatus')->with(StatusCode::STATUS_ERROR);
        $span->expects($this->once())->method('recordException');

        try {
            trace($span, function (): never {
                throw new RuntimeException();
            });
        } catch (RuntimeException) {
        }
    }

    /**
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.61.0/specification/trace/exceptions.md#attributes
     */
    public function test_does_not_record_deprecated_exception_escaped(): void
    {
        $span = $this->createMock(SpanInterface::class);
        $span->expects($this->once())->method('recordException')->with(
            $this->isInstanceOf(RuntimeException::class),
            $this->logicalNot($this->arrayHasKey('exception.escaped')),
        );

        try {
            trace($span, function (): never {
                throw new RuntimeException();
            });
        } catch (RuntimeException) {
        }
    }

    public function test_ends_span_on_exception(): void
    {
        $span = $this->createMock(SpanInterface::class);
        $span->expects($this->once())->method('end');

        try {
            trace($span, function (): never {
                throw new RuntimeException();
            });
        } catch (RuntimeException) {
        }
    }

    public function test_exception_does_not_leak_closure_reference(): void
    {
        // PHP 8.6 caches closures that capture nothing, which would keep $c alive.
        $message = 'from closure';
        $c = static function () use ($message): never {
            throw new RuntimeException($message);
        };
        $r = WeakReference::create($c);
        // php.ini-production leaves the arguments out of backtraces, and a leaked closure would go unnoticed without them.
        ini_set('zend.exception_ignore_args', '0');

        try {
            trace(Span::getInvalid(), $c);
        } catch (Exception $e) {
            // $e has to stay: it keeps the exception, and the backtrace arguments with it, alive for the assertion.
            $c = null;
            $this->assertNull($r->get());
        } finally {
            ini_restore('zend.exception_ignore_args');
        }
    }

    public function test_does_not_keep_argument_references(): void
    {
        trace(Span::getInvalid(), function (object $o): void {
            $r = WeakReference::create($o);
            $o = null;

            $this->assertNull($r->get());
        }, [new stdClass()]);
    }
}
