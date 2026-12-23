<?php

declare(strict_types=1);

namespace OpenTelemetry\Tests\Unit\SDK\Logs\Exporter;

use OpenTelemetry\API\Logs\LogRecord;
use OpenTelemetry\SDK\Common\Export\TransportInterface;
use OpenTelemetry\SDK\Common\Future\CancellationInterface;
use OpenTelemetry\SDK\Common\Future\CompletedFuture;
use OpenTelemetry\SDK\Common\Future\ErrorFuture;
use OpenTelemetry\SDK\Common\Instrumentation\InstrumentationScopeInterface;
use OpenTelemetry\SDK\Logs\Exporter\ConsoleExporter;
use OpenTelemetry\SDK\Logs\LoggerSharedState;
use OpenTelemetry\SDK\Logs\ReadableLogRecord;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * @psalm-suppress UndefinedInterfaceMethod
 */
#[CoversClass(ConsoleExporter::class)]
class ConsoleExporterTest extends TestCase
{
    private TransportInterface $transport;
    private ConsoleExporter $exporter;

    #[\Override]
    public function setUp(): void
    {
        $this->transport = $this->createMock(TransportInterface::class);
        $this->exporter = new ConsoleExporter($this->transport);
    }

    /**
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.64.0/specification/logs/sdk.md#export
     */
    public function test_export(): void
    {
        $batch = [
            (new ReadableLogRecord(
                $this->createStub(InstrumentationScopeInterface::class),
                $this->createStub(LoggerSharedState::class),
                (new LogRecord('foo')),
            )),
        ];

        $cancellation = $this->createStub(CancellationInterface::class);
        $this->transport->expects($this->once())->method('send')
            ->with($this->stringEndsWith(PHP_EOL), $cancellation)
            ->willReturn(new CompletedFuture(null));

        $this->assertTrue($this->exporter->export($batch, $cancellation)->await());
    }

    /**
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.64.0/specification/logs/sdk.md#export
     */
    public function test_export_reports_write_failure(): void
    {
        $error = new RuntimeException('Write failed');
        $this->transport->expects($this->once())->method('send')->willReturn(new ErrorFuture($error));

        $result = $this->exporter->export([]);

        $this->expectExceptionObject($error);
        $result->await();
    }

    public function test_export_includes_event_name(): void
    {
        $batch = [
            (new ReadableLogRecord(
                $this->createStub(InstrumentationScopeInterface::class),
                $this->createStub(LoggerSharedState::class),
                (new LogRecord('foo'))->setEventName('my.event'),
            )),
        ];

        $this->transport->expects($this->once())->method('send')->with($this->callback(function (string $payload): bool {
            $this->assertSame('my.event', json_decode($payload, true)['scopes'][0]['logs'][0]['event_name']);

            return true;
        }));

        $this->exporter->export($batch);
    }

    public function test_force_flush(): void
    {
        $this->assertTrue($this->exporter->forceFlush());
    }

    public function test_shutdown(): void
    {
        $this->assertTrue($this->exporter->shutdown());
    }
}
