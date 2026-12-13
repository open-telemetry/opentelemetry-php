<?php

declare(strict_types=1);

namespace OpenTelemetry\Tests\Unit\Contrib\Zipkin;

use OpenTelemetry\API\Behavior\Internal\Logging;
use OpenTelemetry\API\Behavior\Internal\LogWriter\LogWriterInterface;
use OpenTelemetry\API\Behavior\LogsMessagesTrait;
use OpenTelemetry\Contrib\Zipkin\Exporter;
use OpenTelemetry\SDK\Common\Export\TransportInterface;
use OpenTelemetry\SDK\Common\Future\CompletedFuture;
use OpenTelemetry\SDK\Common\Future\ErrorFuture;
use OpenTelemetry\SDK\Common\Future\FutureInterface;
use OpenTelemetry\Tests\TestState;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * @phan-file-suppress PhanDeprecatedClass
 * @psalm-suppress DeprecatedClass
 */
#[CoversClass(Exporter::class)]
final class ExporterLoggerTest extends TestCase
{
    use TestState;

    private LogWriterInterface&MockObject $globalWriter;

    #[\Override]
    public function setUp(): void
    {
        $this->globalWriter = $this->createMock(LogWriterInterface::class);
        Logging::setLogWriter($this->globalWriter);
    }

    public function test_export_failure_logs_to_injected_logger(): void
    {
        $this->globalWriter->expects($this->never())->method('write');
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('log')->with(
            LogLevel::ERROR,
            'Export failure',
            $this->callback(static fn (array $context): bool => $context['source'] === Exporter::class),
        );

        $exporter = new Exporter($this->transport(new ErrorFuture(new RuntimeException('send failed'))), logger: $logger);
        $this->assertFalse($exporter->export([])->await());
    }

    public function test_without_logger_writes_to_global_writer(): void
    {
        $this->globalWriter->expects($this->once())->method('write')->with(LogLevel::ERROR, 'Export failure');

        $exporter = new Exporter($this->transport(new ErrorFuture(new RuntimeException('send failed'))));
        $this->assertFalse($exporter->export([])->await());
    }

    public function test_subclass_can_declare_its_own_logging(): void
    {
        $exporter = new class($this->transport(new CompletedFuture(null))) extends Exporter {
            use LogsMessagesTrait;

            protected function logger(): LoggerInterface
            {
                return new NullLogger();
            }
        };

        $this->assertTrue($exporter->export([])->await());
    }

    private function transport(FutureInterface $response): TransportInterface
    {
        $transport = $this->createStub(TransportInterface::class);
        $transport->method('send')->willReturn($response);

        return $transport;
    }
}
