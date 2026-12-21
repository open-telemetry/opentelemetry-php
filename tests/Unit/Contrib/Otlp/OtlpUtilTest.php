<?php

declare(strict_types=1);

namespace OpenTelemetry\Tests\Unit\Contrib\Otlp;

use InvalidArgumentException;
use OpenTelemetry\API\Signals;
use OpenTelemetry\Contrib\Otlp\OtlpUtil;
use OpenTelemetry\SDK\Common\Configuration\Variables;
use OpenTelemetry\Tests\TestState;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(OtlpUtil::class)]
class OtlpUtilTest extends TestCase
{
    use TestState;

    public function test_get_user_agent_header(): void
    {
        $header = OtlpUtil::getUserAgentHeader();
        $this->assertArrayHasKey('User-Agent', $header);
        $this->assertNotNull($header['User-Agent']);
    }

    /**
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.61.0/specification/protocol/exporter.md#user-agent
     */
    public function test_user_agent_header_format(): void
    {
        $this->assertMatchesRegularExpression(
            '~^OTel-OTLP-Exporter-PHP/\S+$~',
            OtlpUtil::getUserAgentHeader()['User-Agent'],
        );
    }

    public function test_method_not_defined(): void
    {
        $this->expectException(\UnexpectedValueException::class);
        OtlpUtil::method('foo');
    }

    #[DataProvider('methodProvider')]
    public function test_method(string $signal, string $expected): void
    {
        $method = OtlpUtil::method($signal);
        $this->assertStringContainsString($expected, $method);
    }

    public static function methodProvider(): array
    {
        return [
            [Signals::TRACE, 'TraceService'],
            [Signals::METRICS, 'MetricsService'],
            [Signals::LOGS, 'LogsService'],
        ];
    }

    /**
     * `headers` entries are nullable in file format 1.0, where a null value means "ignore this
     * entry" rather than "send an empty header". Letting one through reaches the PSR-7 request and
     * throws `Header values must be RFC 7230 compatible strings`.
     *
     * @param list<array{name: non-empty-string, value: ?string}> $headers
     *
     * @see https://github.com/open-telemetry/opentelemetry-configuration/blob/v1.0.0/schema/common.yaml
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.62.0/specification/protocol/exporter.md#configuration-options
     */
    #[DataProvider('declarativeHeadersProvider')]
    public function test_headers(array $headers, ?string $headersList, array $expected): void
    {
        $this->assertSame($expected + OtlpUtil::getUserAgentHeader(), OtlpUtil::headers($headers, $headersList));
    }

    /**
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.62.0/specification/protocol/exporter.md#user-agent
     */
    public function test_configured_user_agent_replaces_default(): void
    {
        $this->assertSame(
            ['user-agent' => 'my-app'],
            OtlpUtil::headers([['name' => 'user-agent', 'value' => 'my-app']], null),
        );
    }

    /**
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.62.0/specification/protocol/exporter.md#user-agent
     */
    public function test_get_headers_configured_user_agent_replaces_default(): void
    {
        $this->setEnvironmentVariable(Variables::OTEL_EXPORTER_OTLP_HEADERS, 'user-agent=my-app');

        $this->assertSame(['user-agent' => 'my-app'], OtlpUtil::getHeaders(Signals::TRACE));
    }

    public static function declarativeHeadersProvider(): array
    {
        return [
            'empty' => [[], null, []],
            'headers only' => [
                [['name' => 'foo', 'value' => 'bar']],
                null,
                ['foo' => 'bar'],
            ],
            'headers_list only' => [
                [],
                'foo=bar,baz=bat',
                ['foo' => 'bar', 'baz' => 'bat'],
            ],
            'null value is dropped, siblings are kept' => [
                [
                    ['name' => 'foo', 'value' => 'bar'],
                    ['name' => 'unset-by-substitution', 'value' => null],
                ],
                null,
                ['foo' => 'bar'],
            ],
            'headers take precedence over headers_list' => [
                [['name' => 'foo', 'value' => 'from-headers']],
                'foo=from-list,baz=bat',
                ['foo' => 'from-headers', 'baz' => 'bat'],
            ],
            // a dropped entry leaves no key behind, so a `headers_list` entry of the same name
            // still applies — "ignore this entry", not "suppress this header"
            'null value leaves headers_list to supply the name' => [
                [['name' => 'foo', 'value' => null]],
                'foo=from-list',
                ['foo' => 'from-list'],
            ],
            'headers take precedence over headers_list regardless of case' => [
                [['name' => 'Authorization', 'value' => 'from-headers']],
                'authorization=from-list',
                ['Authorization' => 'from-headers'],
            ],
            'headers_list values are percent-decoded' => [
                [],
                'Authorization=Bearer%20secret',
                ['Authorization' => 'Bearer secret'],
            ],
            'headers_list keys are not percent-decoded' => [
                [],
                'x%41=b',
                ['x%41' => 'b'],
            ],
        ];
    }

    /**
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.61.0/specification/protocol/exporter.md#specifying-headers-via-environment-variables
     */
    #[TestWith(['k=50%'])]
    #[TestWith(['k=%FF'])]
    public function test_headers_list_rejects_bad_encoding(string $headersList): void
    {
        $this->expectException(InvalidArgumentException::class);

        OtlpUtil::headers([], $headersList);
    }

    /**
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.61.0/specification/protocol/exporter.md#specifying-headers-via-environment-variables
     */
    #[TestWith(['k=50%'])]
    #[TestWith(['k=%FF'])]
    public function test_get_headers_rejects_bad_encoding(string $value): void
    {
        $this->setEnvironmentVariable(Variables::OTEL_EXPORTER_OTLP_HEADERS, $value);

        $this->expectException(InvalidArgumentException::class);

        OtlpUtil::getHeaders(Signals::TRACE);
    }

    public function test_get_headers_does_not_decode_keys(): void
    {
        $this->setEnvironmentVariable(Variables::OTEL_EXPORTER_OTLP_HEADERS, 'x%41=b%20c');

        $this->assertSame('b c', OtlpUtil::getHeaders(Signals::TRACE)['x%41'] ?? null);
    }

    #[DataProvider('headersProvider')]
    public function test_get_headers(string $signal, array $env, array $expected): void
    {
        foreach ($env as $var => $value) {
            $this->setEnvironmentVariable($var, $value);
        }
        $headers = OtlpUtil::getHeaders($signal);

        $this->assertGreaterThanOrEqual(count($expected), $headers);
        foreach ($expected as $key => $value) {
            $this->assertArrayHasKey($key, $headers);
            $this->assertSame($value, $headers[$key]);
        }
    }

    public static function headersProvider(): array
    {
        return [
            'trace' => [
                'signal' => Signals::TRACE,
                'env' => [
                    Variables::OTEL_EXPORTER_OTLP_TRACES_HEADERS => 'foo=bar,baz=bat',
                ],
                'expected' => [
                    'foo' => 'bar',
                    'baz' => 'bat',
                ],
            ],
            'trace with default' => [
                'signal' => Signals::TRACE,
                'env' => [
                    Variables::OTEL_EXPORTER_OTLP_HEADERS => 'foo=bar,baz=bat',
                ],
                'expected' => [
                    'foo' => 'bar',
                    'baz' => 'bat',
                ],
            ],
            'metrics' => [
                'signal' => Signals::METRICS,
                'env' => [
                    Variables::OTEL_EXPORTER_OTLP_METRICS_HEADERS => 'foo=bar,baz=bat',
                ],
                'expected' => [
                    'foo' => 'bar',
                    'baz' => 'bat',
                ],
            ],
            'metrics with default' => [
                'signal' => Signals::METRICS,
                'env' => [
                    Variables::OTEL_EXPORTER_OTLP_HEADERS => 'foo=bar,baz=bat',
                ],
                'expected' => [
                    'foo' => 'bar',
                    'baz' => 'bat',
                ],
            ],
            'logs' => [
                'signal' => Signals::LOGS,
                'env' => [
                    Variables::OTEL_EXPORTER_OTLP_LOGS_HEADERS => 'foo=bar,baz=bat',
                ],
                'expected' => [
                    'foo' => 'bar',
                    'baz' => 'bat',
                ],
            ],
            'logs with default' => [
                'signal' => Signals::LOGS,
                'env' => [
                    Variables::OTEL_EXPORTER_OTLP_HEADERS => 'foo=bar,baz=bat',
                ],
                'expected' => [
                    'foo' => 'bar',
                    'baz' => 'bat',
                ],
            ],
            'url-encoded values' => [
                'signal' => Signals::TRACE,
                'env' => [
                    Variables::OTEL_EXPORTER_OTLP_HEADERS => 'Authorization=Bearer%20secret,foo=%21%40%23%24%25%5E%26%2A%28%29',
                ],
                'expected' => [
                    'Authorization' => 'Bearer secret',
                    'foo' => '!@#$%^&*()',
                ],
            ],
        ];
    }
}
