<?php

declare(strict_types=1);

namespace OpenTelemetry\Tests\Unit\SDK\Metrics\MetricExporter;

use OpenTelemetry\API\Behavior\Internal\Logging;
use OpenTelemetry\API\Behavior\Internal\LogWriter\LogWriterInterface;
use OpenTelemetry\API\Behavior\LogsMessagesTrait;
use OpenTelemetry\SDK\Common\Attribute\Attributes;
use OpenTelemetry\SDK\Common\Export\Stream\StreamTransport;
use OpenTelemetry\SDK\Common\Instrumentation\InstrumentationScope;
use OpenTelemetry\SDK\Metrics\Data\Metric;
use OpenTelemetry\SDK\Metrics\Data\NumberDataPoint;
use OpenTelemetry\SDK\Metrics\Data\Sum;
use OpenTelemetry\SDK\Metrics\Data\Temporality;
use OpenTelemetry\SDK\Metrics\MetricExporter\ConsoleMetricExporter;
use OpenTelemetry\SDK\Resource\ResourceInfoFactory;
use OpenTelemetry\Tests\TestState;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;
use Psr\Log\NullLogger;

#[CoversClass(ConsoleMetricExporter::class)]
final class ConsoleMetricExporterLoggerTest extends TestCase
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
            $this->stringContains('Error converting metrics'),
            $this->callback(static fn (array $context): bool => $context['source'] === ConsoleMetricExporter::class),
        );

        $exporter = new ConsoleMetricExporter(transport: $this->transport(), logger: $logger);
        $this->assertFalse($exporter->export([$this->invalidUtf8Metric()]));
    }

    public function test_without_logger_writes_to_global_writer(): void
    {
        $this->globalWriter->expects($this->once())->method('write')->with(LogLevel::WARNING, $this->stringContains('Error converting metrics'));

        $exporter = new ConsoleMetricExporter(transport: $this->transport());
        $this->assertFalse($exporter->export([$this->invalidUtf8Metric()]));
    }

    public function test_subclass_can_declare_its_own_logging(): void
    {
        $exporter = new class(null, $this->transport()) extends ConsoleMetricExporter {
            use LogsMessagesTrait;

            protected function logger(): LoggerInterface
            {
                return new NullLogger();
            }
        };

        $this->assertTrue($exporter->export([]));
    }

    private function transport(): StreamTransport
    {
        return new StreamTransport(fopen('php://memory', 'a+b'), 'application/json');
    }

    private function invalidUtf8Metric(): Metric
    {
        return new Metric(
            new InstrumentationScope('test', null, null, Attributes::create([])),
            ResourceInfoFactory::emptyResource(),
            "\xB1\x31",
            null,
            null,
            new Sum([new NumberDataPoint(1, Attributes::create([]), 0, 1)], Temporality::CUMULATIVE, true),
        );
    }
}
