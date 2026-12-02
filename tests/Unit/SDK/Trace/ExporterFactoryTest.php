<?php

declare(strict_types=1);

namespace OpenTelemetry\Tests\Unit\SDK\Trace;

use Exception;
use Http\Discovery\Psr18ClientDiscovery;
use Http\Discovery\Strategy\MockClientStrategy;
use OpenTelemetry\API\Behavior\Internal\Logging;
use OpenTelemetry\Contrib;
use OpenTelemetry\SDK\Trace\ExporterFactory;
use OpenTelemetry\SDK\Trace\SpanExporter\ConsoleSpanExporter;
use OpenTelemetry\Tests\TestState;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[CoversClass(ExporterFactory::class)]
class ExporterFactoryTest extends TestCase
{
    use TestState;

    #[\Override]
    public function setUp(): void
    {
        Psr18ClientDiscovery::prependStrategy(MockClientStrategy::class);
    }

    /**
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.62.0/specification/configuration/sdk-environment-variables.md#enum
     */
    #[DataProvider('noneExporterProvider')]
    #[Group('trace-compliance')]
    public function test_accepts_none_exporter_env_var(string $exporter): void
    {
        $this->setEnvironmentVariable('OTEL_TRACES_EXPORTER', $exporter);
        $factory = new ExporterFactory();
        $this->assertNull($factory->create());
    }

    public static function noneExporterProvider(): array
    {
        return [['none'], ['None'], ['NONE']];
    }

    public function test_unknown_exporter_message_preserves_case(): void
    {
        $this->setEnvironmentVariable('OTEL_TRACES_EXPORTER', 'Console2');
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Console2');

        (new ExporterFactory())->create();
    }

    /**
     * @param class-string $expected
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.62.0/specification/configuration/sdk-environment-variables.md#enum
     */
    #[DataProvider('envProvider')]
    #[Group('trace-compliance')]
    public function test_create_from_environment(string $exporter, array $env, string $expected): void
    {
        $this->setEnvironmentVariable('OTEL_TRACES_EXPORTER', $exporter);
        foreach ($env as $k => $v) {
            $this->setEnvironmentVariable($k, $v);
        }
        $factory = new ExporterFactory();
        $this->assertInstanceOf($expected, $factory->create());
    }

    public static function envProvider(): array
    {
        return [
            'otlp+http/protobuf from traces protocol' => [
                'otlp',
                ['OTEL_EXPORTER_OTLP_TRACES_PROTOCOL' => 'http/protobuf'],
                Contrib\Otlp\SpanExporter::class,
            ],
            'otlp+http/protobuf from protocol' => [
                'otlp',
                ['OTEL_EXPORTER_OTLP_PROTOCOL' => 'http/protobuf'],
                Contrib\Otlp\SpanExporter::class,
            ],
            'otlp+grpc from traces protocol' => [
                'otlp',
                ['OTEL_EXPORTER_OTLP_TRACES_PROTOCOL' => 'grpc'],
                Contrib\Otlp\SpanExporter::class,
            ],
            'otlp+grpc from protocol' => [
                'otlp',
                ['OTEL_EXPORTER_OTLP_PROTOCOL' => 'grpc'],
                Contrib\Otlp\SpanExporter::class,
            ],
            'otlp+json from protocol' => [
                'otlp',
                ['OTEL_EXPORTER_OTLP_PROTOCOL' => 'http/json'],
                Contrib\Otlp\SpanExporter::class,
            ],
            'console' => [
                'console', [], ConsoleSpanExporter::class,
            ],
            'mixed case console' => [
                'Console', [], ConsoleSpanExporter::class,
            ],
        ];
    }

    /**
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.62.0/specification/configuration/sdk-environment-variables.md#enum
     */
    #[Group('trace-compliance')]
    public function test_otlp_unknown_protocol_uses_default(): void
    {
        Logging::disable();
        $this->setEnvironmentVariable('OTEL_TRACES_EXPORTER', 'otlp');
        $this->setEnvironmentVariable('OTEL_EXPORTER_OTLP_PROTOCOL', 'foo');
        $factory = new ExporterFactory();
        $this->assertInstanceOf(Contrib\Otlp\SpanExporter::class, $factory->create());
    }

    #[DataProvider('invalidEnvProvider')]
    #[Group('trace-compliance')]
    public function test_throws_exception_for_invalid_or_unsupported_exporter_configs(string $exporter, array $env = []): void
    {
        $this->setEnvironmentVariable('OTEL_TRACES_EXPORTER', $exporter);
        foreach ($env as $k => $v) {
            $this->setEnvironmentVariable($k, $v);
        }
        $factory = new ExporterFactory();
        $this->expectException(Exception::class);
        $factory->create();
    }

    public static function invalidEnvProvider(): array
    {
        return [
            'unknown exporter' => ['foo'],
            'multiple exporters' => ['console,zipkin'],
        ];
    }
}
