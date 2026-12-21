<?php

declare(strict_types=1);

namespace OpenTelemetry\Tests\Unit\API\Instrumentation;

use ArrayObject;
use OpenTelemetry\API\Instrumentation\Configurator;
use OpenTelemetry\API\Instrumentation\WithSpanHandler;
use OpenTelemetry\API\Trace\SpanKind;
use OpenTelemetry\API\Trace\StatusCode;
use OpenTelemetry\Context\ScopeInterface;
use OpenTelemetry\SDK\Trace\ImmutableSpan;
use OpenTelemetry\SDK\Trace\SpanExporter\InMemoryExporter;
use OpenTelemetry\SDK\Trace\SpanProcessor\SimpleSpanProcessor;
use OpenTelemetry\SDK\Trace\TracerProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(WithSpanHandler::class)]
class WithSpanHandlerTest extends TestCase
{
    private ScopeInterface $scope;
    private ArrayObject $storage;

    #[\Override]
    public function setUp(): void
    {
        $this->storage = new ArrayObject();
        $tracerProvider = new TracerProvider(
            new SimpleSpanProcessor(
                new InMemoryExporter($this->storage)
            )
        );

        $this->scope = Configurator::create()
            ->withTracerProvider($tracerProvider)
            ->activate();
    }

    #[\Override]
    public function tearDown(): void
    {
        $this->scope->detach();
    }

    /**
     * @see https://github.com/open-telemetry/semantic-conventions/blob/v1.46.0/docs/registry/attributes/code.md#code-function-name
     */
    public function test_creates_span_with_all_values(): void
    {
        $name = 'foo';
        $kind = SpanKind::KIND_CLIENT;
        $attributes = ['foo' => 'bar'];
        WithSpanHandler::pre(
            null,
            [],
            'My\\Class',
            'some_function',
            'a_file.php',
            99,
            ['name' => $name, 'span_kind' => $kind],
            $attributes,
        );
        $this->assertCount(0, $this->storage);
        WithSpanHandler::post(null, [], null, null);

        $this->assertCount(1, $this->storage);
        /** @var ImmutableSpan $span */
        $span = $this->storage->offsetGet(0);

        $this->assertSame($name, $span->getName());
        $this->assertSame($kind, $span->getKind());
        $this->assertSame([
            'code.function.name' => 'My\Class::some_function',
            'code.file.path' => 'a_file.php',
            'code.line.number' => 99,
            'foo' => 'bar',
        ], $span->getAttributes()->toArray());
        $this->assertSame('https://opentelemetry.io/schemas/1.46.0', $span->getInstrumentationScope()->getSchemaUrl());
    }

    public function test_function_name_without_class(): void
    {
        WithSpanHandler::pre(null, [], null, 'some_function', null, null, [], []);
        WithSpanHandler::post(null, [], null, null);

        /** @var ImmutableSpan $span */
        $span = $this->storage->offsetGet(0);
        $this->assertSame('some_function', $span->getAttributes()->get('code.function.name'));
    }

    public function test_uses_named_span_name_argument(): void
    {
        WithSpanHandler::pre(null, [], 'My\\Class', 'some_function', null, null, ['span_name' => 'x'], []);
        WithSpanHandler::post(null, [], null, null);

        /** @var ImmutableSpan $span */
        $span = $this->storage->offsetGet(0);
        $this->assertSame('x', $span->getName());
    }

    public function test_span_name_takes_precedence_over_name(): void
    {
        WithSpanHandler::pre(null, [], 'My\\Class', 'some_function', null, null, ['span_name' => 'x', 'name' => 'y'], []);
        WithSpanHandler::post(null, [], null, null);

        /** @var ImmutableSpan $span */
        $span = $this->storage->offsetGet(0);
        $this->assertSame('x', $span->getName());
    }

    public function test_uses_default_name_when_span_name_is_not_a_string(): void
    {
        /** @psalm-suppress InvalidArgument */
        WithSpanHandler::pre(null, [], 'My\\Class', 'some_function', null, null, ['span_name' => 123], []); // @phpstan-ignore argument.type
        WithSpanHandler::post(null, [], null, null);

        /** @var ImmutableSpan $span */
        $span = $this->storage->offsetGet(0);
        $this->assertSame('My\\Class::some_function', $span->getName());
    }

    /**
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.61.0/specification/trace/exceptions.md#attributes
     */
    public function test_records_exception(): void
    {
        WithSpanHandler::pre(null, [], 'My\\Class', 'foo', null, null, [], []);
        WithSpanHandler::post(null, [], null, new RuntimeException('boom'));

        /** @var ImmutableSpan $span */
        $span = $this->storage->offsetGet(0);
        $this->assertSame(StatusCode::STATUS_ERROR, $span->getStatus()->getCode());
        $this->assertCount(1, $span->getEvents());
        $event = $span->getEvents()[0];
        $this->assertSame('exception', $event->getName());
        $this->assertSame('boom', $event->getAttributes()->get('exception.message'));
        $this->assertFalse($event->getAttributes()->has('exception.escaped'));
    }

    #[DataProvider('defaultsProvider')]
    public function test_defaults(string $class, string $function, string $expected): void
    {
        $this->assertCount(0, $this->storage);
        WithSpanHandler::pre(null, [], $class, $function, null, null, [], []);
        WithSpanHandler::post(null, [], null, null);

        $this->assertCount(1, $this->storage);
        /** @var ImmutableSpan $span */
        $span = $this->storage->offsetGet(0);

        $this->assertSame($expected, $span->getName());
        $this->assertSame(SpanKind::KIND_INTERNAL, $span->getKind());
    }

    public static function defaultsProvider(): array
    {
        return [
            ['My\\Class', 'foo', 'My\\Class::foo'],
            ['', 'foo', 'foo'],
        ];
    }
}
