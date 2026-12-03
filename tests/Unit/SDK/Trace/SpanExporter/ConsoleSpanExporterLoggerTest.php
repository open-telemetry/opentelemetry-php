<?php

declare(strict_types=1);

namespace OpenTelemetry\Tests\Unit\SDK\Trace\SpanExporter;

use OpenTelemetry\API\Behavior\Internal\Logging;
use OpenTelemetry\API\Behavior\Internal\LogWriter\LogWriterInterface;
use OpenTelemetry\API\Behavior\LogsMessagesTrait;
use OpenTelemetry\SDK\Common\Export\Stream\StreamTransport;
use OpenTelemetry\SDK\Trace\SpanConverterInterface;
use OpenTelemetry\SDK\Trace\SpanExporter\ConsoleSpanExporter;
use OpenTelemetry\Tests\TestState;
use OpenTelemetry\Tests\Unit\SDK\Util\SpanData;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;
use Psr\Log\NullLogger;

#[CoversClass(ConsoleSpanExporter::class)]
final class ConsoleSpanExporterLoggerTest extends TestCase
{
    use TestState;

    private LogWriterInterface&MockObject $globalWriter;

    #[\Override]
    public function setUp(): void
    {
        $this->globalWriter = $this->createMock(LogWriterInterface::class);
        Logging::setLogWriter($this->globalWriter);
    }

    public function test_exporter_logs_to_injected_logger(): void
    {
        $this->globalWriter->expects($this->never())->method('write');
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('log')->with(
            LogLevel::WARNING,
            $this->stringContains('Error converting span'),
            $this->callback(static fn (array $context): bool => $context['source'] === ConsoleSpanExporter::class),
        );

        $exporter = new ConsoleSpanExporter($this->transport(), $this->invalidUtf8Converter(), $logger);
        $exporter->export([new SpanData()])->await();
    }

    public function test_without_logger_writes_to_global_writer(): void
    {
        $this->globalWriter->expects($this->once())->method('write')->with(LogLevel::WARNING, $this->stringContains('Error converting span'));

        $exporter = new ConsoleSpanExporter($this->transport(), $this->invalidUtf8Converter());
        $exporter->export([new SpanData()])->await();
    }

    public function test_subclass_can_declare_its_own_logging(): void
    {
        $exporter = new class($this->transport()) extends ConsoleSpanExporter {
            use LogsMessagesTrait;

            protected function logger(): LoggerInterface
            {
                return new NullLogger();
            }
        };

        $this->assertTrue($exporter->export([])->await());
    }

    private function transport(): StreamTransport
    {
        return new StreamTransport(fopen('php://memory', 'a+b'), 'application/json');
    }

    private function invalidUtf8Converter(): SpanConverterInterface
    {
        $converter = $this->createStub(SpanConverterInterface::class);
        $converter->method('convert')->willReturn(["\xB1\x31"]);

        return $converter;
    }
}
