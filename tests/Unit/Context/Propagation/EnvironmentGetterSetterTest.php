<?php

declare(strict_types=1);

namespace OpenTelemetry\Tests\Unit\Context\Propagation;

use OpenTelemetry\API\Trace\Propagation\TraceContextPropagator;
use OpenTelemetry\API\Trace\Span;
use OpenTelemetry\API\Trace\SpanContext;
use OpenTelemetry\API\Trace\TraceFlags;
use OpenTelemetry\API\Trace\TraceState;
use OpenTelemetry\Context\Context;
use OpenTelemetry\Context\Propagation\EnvironmentGetterSetter;
use OpenTelemetry\Tests\TestState;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(EnvironmentGetterSetter::class)]
class EnvironmentGetterSetterTest extends TestCase
{
    use TestState;

    #[\Override]
    protected function tearDown(): void
    {
        $this->restoreEnvironmentVariables();
    }

    public function test_get_instance(): void
    {
        $instance = EnvironmentGetterSetter::getInstance();

        $this->assertInstanceOf(EnvironmentGetterSetter::class, $instance);
    }

    public function test_keys_from_environment(): void
    {
        $carrier = [];
        $this->setEnvironmentVariable('A', 'alpha');
        $this->setEnvironmentVariable('B', 'beta=bravo');

        $map = new EnvironmentGetterSetter();
        $keys = $map->keys($carrier);
        $this->assertContains('A', $keys);
        $this->assertContains('B', $keys);
    }

    /**
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.61.0/specification/context/env-carriers.md#key-name-normalization
     */
    public function test_keys_returns_only_normalized_names(): void
    {
        $this->setEnvironmentVariable('TRACEPARENT', 'value');
        $this->setEnvironmentVariable('lowercase', 'value');
        $this->setEnvironmentVariable('WITH-DASH', 'value');
        $this->setEnvironmentVariable('1LEADING_DIGIT', 'value');

        $keys = (new EnvironmentGetterSetter())->keys([]);

        $this->assertContains('TRACEPARENT', $keys);
        $this->assertNotContains('lowercase', $keys);
        $this->assertNotContains('LOWERCASE', $keys);
        $this->assertNotContains('WITH-DASH', $keys);
        $this->assertNotContains('1LEADING_DIGIT', $keys);
    }

    public function test_keys_with_empty_environment(): void
    {
        foreach (array_keys(getenv()) as $key) {
            $this->setEnvironmentVariable($key, null);
        }
        $map = new EnvironmentGetterSetter();

        $this->assertSame([], $map->keys([]));
    }

    public function test_get_values_from_environment(): void
    {
        $this->setEnvironmentVariable('A', 'alpha');
        $this->setEnvironmentVariable('B', 'beta');
        $map = new EnvironmentGetterSetter();

        $this->assertSame('alpha', $map->get([], 'a'));
        $this->assertSame('beta', $map->get([], 'b'));
    }

    /**
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.61.0/specification/context/env-carriers.md#key-name-normalization
     */
    public function test_get_empty_key_reads_underscore(): void
    {
        $this->setEnvironmentVariable('_', 'underscore');
        $map = new EnvironmentGetterSetter();

        $this->assertSame('underscore', $map->get([], ''));
    }

    /**
     * @param non-empty-string $key
     *
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.61.0/specification/context/env-carriers.md#key-name-normalization
     */
    #[DataProvider('normalizationProvider')]
    public function test_get_normalizes_key(string $key, string $normalized): void
    {
        $this->setEnvironmentVariable($normalized, 'value');

        $this->assertSame('value', (new EnvironmentGetterSetter())->get([], $key));
        $this->assertSame(['value'], (new EnvironmentGetterSetter())->getAll([], $key));
    }

    /**
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.61.0/specification/context/env-carriers.md#key-name-normalization
     */
    public function test_get_does_not_read_non_normalized_name(): void
    {
        $this->setEnvironmentVariable('x-b3-traceid', 'value');

        $this->assertNull((new EnvironmentGetterSetter())->get([], 'x-b3-traceid'));
    }

    /**
     * @param non-empty-string $key
     *
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.61.0/specification/context/env-carriers.md#key-name-normalization
     */
    #[DataProvider('normalizationProvider')]
    public function test_set_normalizes_key(string $key, string $normalized): void
    {
        $this->setEnvironmentVariable($normalized, null);
        $carrier = [];

        (new EnvironmentGetterSetter())->set($carrier, $key, 'value');

        $this->assertSame('value', getenv($normalized));
    }

    public static function normalizationProvider(): array
    {
        return [
            'lowercase' => ['traceparent', 'TRACEPARENT'],
            'dash' => ['x-b3-traceid', 'X_B3_TRACEID'],
            'dot and space' => ['a.b c', 'A_B_C'],
            'non-ascii' => ["caf\u{e9}", 'CAF_'],
            'invalid utf-8' => ["caf\xe9", 'CAF_'],
            'leading digit' => ['1abc', '_1ABC'],
            'already normalized' => ['_FOO_1', '_FOO_1'],
        ];
    }

    public function test_for_get_with_nonexistent_key(): void
    {
        $map = new EnvironmentGetterSetter();

        $this->assertNull($map->get([], 'not_exist'));
    }

    public function test_can_get_integer_value(): void
    {
        $this->setEnvironmentVariable('A', '1');
        $map = new EnvironmentGetterSetter();

        $this->assertSame('1', $map->get([], 'a'));
    }

    public function test_can_get_all_values_from_environment(): void
    {
        $this->setEnvironmentVariable('A', 'alpha');
        $this->setEnvironmentVariable('B', 'beta');
        $map = new EnvironmentGetterSetter();

        $this->assertSame(['alpha'], $map->getAll([], 'a'));
        $this->assertSame(['beta'], $map->getAll([], 'b'));
    }

    public function test_for_get_all_with_nonexistent_key(): void
    {
        $map = new EnvironmentGetterSetter();

        $this->assertSame([], $map->getAll([], 'not_exist'));
    }

    public function test_set_environment(): void
    {
        $carrier = [];
        $map = new EnvironmentGetterSetter();

        $map->set($carrier, 'b', 'beta');
        $this->assertSame('beta', $map->get($carrier, 'b'));
        $this->assertSame('beta', getenv('B'));
    }

    /**
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.61.0/specification/context/env-carriers.md#key-name-normalization
     */
    public function test_set_empty_key_writes_underscore(): void
    {
        $this->setEnvironmentVariable('_', null);
        $carrier = [];

        (new EnvironmentGetterSetter())->set($carrier, '', 'alpha');

        $this->assertSame('alpha', getenv('_'));
    }

    /**
     * @param non-empty-string $key
     *
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.61.0/specification/context/env-carriers.md#key-name-normalization
     */
    #[DataProvider('normalizationProvider')]
    public function test_set_writes_normalized_key_to_array_carrier(string $key, string $normalized): void
    {
        $this->setEnvironmentVariable($normalized, null);
        $carrier = ['OTHER' => 'kept'];

        (new EnvironmentGetterSetter())->set($carrier, $key, 'value');

        $this->assertSame(['OTHER' => 'kept', $normalized => 'value'], $carrier);
    }

    public function test_set_with_array_carrier_also_writes_environment(): void
    {
        $this->setEnvironmentVariable('TRACEPARENT', null);
        $carrier = [];

        (new EnvironmentGetterSetter())->set($carrier, 'traceparent', 'value');

        $this->assertSame(['TRACEPARENT' => 'value'], $carrier);
        $this->assertSame('value', getenv('TRACEPARENT'));
    }

    public function test_set_leaves_non_array_carrier_untouched(): void
    {
        $this->setEnvironmentVariable('TRACEPARENT', null);
        $carrier = null;

        (new EnvironmentGetterSetter())->set($carrier, 'traceparent', 'value');

        $this->assertNull($carrier);
        $this->assertSame('value', getenv('TRACEPARENT'));
    }

    /**
     * @param non-empty-string $key
     *
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.61.0/specification/context/env-carriers.md#key-name-normalization
     */
    #[DataProvider('normalizationProvider')]
    public function test_get_reads_normalized_key_from_array_carrier(string $key, string $normalized): void
    {
        $this->setEnvironmentVariable($normalized, null);
        $carrier = [$normalized => 'value'];

        $this->assertSame('value', (new EnvironmentGetterSetter())->get($carrier, $key));
        $this->assertSame(['value'], (new EnvironmentGetterSetter())->getAll($carrier, $key));
    }

    /**
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.61.0/specification/context/env-carriers.md#key-name-normalization
     */
    public function test_get_does_not_read_non_normalized_name_from_array_carrier(): void
    {
        $this->setEnvironmentVariable('X_B3_TRACEID', null);
        $carrier = ['x-b3-traceid' => 'value'];

        $this->assertNull((new EnvironmentGetterSetter())->get($carrier, 'x-b3-traceid'));
        $this->assertSame([], (new EnvironmentGetterSetter())->getAll($carrier, 'x-b3-traceid'));
    }

    public function test_get_prefers_array_carrier_over_environment(): void
    {
        $this->setEnvironmentVariable('A', 'from-environment');

        $this->assertSame('from-carrier', (new EnvironmentGetterSetter())->get(['A' => 'from-carrier'], 'a'));
    }

    public function test_get_falls_back_to_environment_when_array_carrier_lacks_key(): void
    {
        $this->setEnvironmentVariable('A', 'from-environment');

        $this->assertSame('from-environment', (new EnvironmentGetterSetter())->get(['B' => 'from-carrier'], 'a'));
    }

    public function test_get_falls_back_to_environment_when_array_carrier_value_is_not_a_string(): void
    {
        $this->setEnvironmentVariable('A', 'from-environment');

        $this->assertSame('from-environment', (new EnvironmentGetterSetter())->get(['A' => 1], 'a'));
    }

    /**
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.61.0/specification/context/env-carriers.md#key-name-normalization
     */
    public function test_keys_merges_array_carrier_and_environment_without_duplicates(): void
    {
        $this->setEnvironmentVariable('IN_BOTH', 'value');
        $this->setEnvironmentVariable('IN_ENVIRONMENT', 'value');
        $this->setEnvironmentVariable('IN_CARRIER', null);
        $carrier = [
            'IN_CARRIER' => 'value',
            'IN_BOTH' => 'value',
            'carrier-not-normalized' => 'value',
            0 => 'value',
        ];

        $keys = (new EnvironmentGetterSetter())->keys($carrier);

        $this->assertSame(['IN_CARRIER', 'IN_BOTH'], array_slice($keys, 0, 2));
        $this->assertContains('IN_ENVIRONMENT', $keys);
        $this->assertSame(array_values(array_unique($keys)), $keys);
        $this->assertNotContains('carrier-not-normalized', $keys);
        $this->assertNotContains('CARRIER_NOT_NORMALIZED', $keys);
        $this->assertNotContains('0', $keys);
    }

    public function test_keys_skips_array_carrier_value_that_is_not_a_string(): void
    {
        $this->setEnvironmentVariable('OTEL_TEST_KEYS_NON_STRING', null);
        $carrier = ['OTEL_TEST_KEYS_NON_STRING' => 1];

        $this->assertNotContains('OTEL_TEST_KEYS_NON_STRING', (new EnvironmentGetterSetter())->keys($carrier));
    }

    public function test_trace_context_round_trips_through_copy_of_environment(): void
    {
        $this->setEnvironmentVariable('TRACEPARENT', null);
        $this->setEnvironmentVariable('TRACESTATE', null);
        $spanContext = SpanContext::create(
            '4bf92f3577b34da6a3ce929d0e0e4736',
            '00f067aa0ba902b7',
            TraceFlags::SAMPLED,
            new TraceState('vendor=value'),
        );
        $context = Context::getRoot()->withContextValue(Span::wrap($spanContext));
        $propagator = TraceContextPropagator::getInstance();
        $map = EnvironmentGetterSetter::getInstance();
        $environment = getenv();

        $propagator->inject($environment, $map, $context);

        // drop the process environment values, so that only the array can provide them
        putenv('TRACEPARENT');
        putenv('TRACESTATE');
        $extracted = Span::fromContext($propagator->extract($environment, $map, Context::getRoot()))->getContext();

        $this->assertSame('4bf92f3577b34da6a3ce929d0e0e4736', $extracted->getTraceId());
        $this->assertSame('00f067aa0ba902b7', $extracted->getSpanId());
        $this->assertSame(TraceFlags::SAMPLED, $extracted->getTraceFlags());
        $this->assertSame('vendor=value', (string) $extracted->getTraceState());
    }
}
