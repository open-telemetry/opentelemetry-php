<?php

declare(strict_types=1);

namespace OpenTelemetry\Tests\Unit\SDK\Trace;

use OpenTelemetry\API\Trace\Span;
use OpenTelemetry\API\Trace\SpanContext;
use OpenTelemetry\API\Trace\SpanContextInterface;
use OpenTelemetry\API\Trace\SpanKind;
use OpenTelemetry\API\Trace\TraceFlags;
use OpenTelemetry\Context\Context;
use OpenTelemetry\SDK\Common\Attribute\AttributesFactoryInterface;
use OpenTelemetry\SDK\Common\Attribute\AttributesInterface;
use OpenTelemetry\SDK\Common\Instrumentation\InstrumentationScope;
use OpenTelemetry\SDK\Resource\ResourceInfo;
use OpenTelemetry\SDK\Trace\IdGeneratorInterface;
use OpenTelemetry\SDK\Trace\RandomTraceIdGeneratorInterface;
use OpenTelemetry\SDK\Trace\ReadableSpanInterface;
use OpenTelemetry\SDK\Trace\SamplerInterface;
use OpenTelemetry\SDK\Trace\SamplingResult;
use OpenTelemetry\SDK\Trace\SpanBuilder;
use OpenTelemetry\SDK\Trace\SpanLimits;
use OpenTelemetry\SDK\Trace\SpanProcessorInterface;
use OpenTelemetry\SDK\Trace\TracerSharedState;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;

#[CoversClass(SpanBuilder::class)]
class SpanBuilderTest extends TestCase
{
    private const TRACE_ID = 'e4a8d4e0d75c0702200af2882cb16c6b';
    private const SPAN_ID = '46701247e52c2d1b';
    private SpanBuilder $builder;
    /** @var SamplerInterface&MockObject $sampler */
    private SamplerInterface $sampler;
    /** @var IdGeneratorInterface&MockObject $idGenerator */
    private IdGeneratorInterface $idGenerator;
    /** @var SpanProcessorInterface&Stub $spanProcessor */
    private Stub $spanProcessor;
    /** @var LoggerInterface&MockObject $logger */
    private LoggerInterface $logger;
    #[\Override]
    public function setUp(): void
    {
        $instrumentationScope = new InstrumentationScope(
            's',
            '1.0',
            'https://example.com/schema',
            $this->createStub(AttributesInterface::class)
        ); //final
        $attributesFactory = $this->createMock(AttributesFactoryInterface::class);
        $spanLimits = new SpanLimits(
            $attributesFactory,
            $attributesFactory,
            $attributesFactory,
            10,
            10,
        );
        $this->sampler = $this->createMock(SamplerInterface::class);
        $this->idGenerator = $this->createMock(IdGeneratorInterface::class);
        $this->spanProcessor = $this->createStub(SpanProcessorInterface::class);
        $this->logger = $this->createMock(LoggerInterface::class);
        $sharedState = new TracerSharedState(
            $this->idGenerator,
            $this->createStub(ResourceInfo::class),
            $spanLimits,
            $this->sampler,
            [$this->spanProcessor],
            logger: $this->logger,
        );
        $this->builder = new SpanBuilder('foo', $instrumentationScope, $sharedState);
    }

    public function test_start_span(): void
    {
        $this->sampler->expects($this->once())->method('shouldSample')->willReturn(new SamplingResult(SamplingResult::RECORD_AND_SAMPLE));
        $this->idGenerator->method('generateTraceId')->willReturn(self::TRACE_ID);
        $this->idGenerator->method('generateSpanId')->willReturn(self::SPAN_ID);
        $linkContext = $this->createMock(SpanContextInterface::class);
        $linkContext->method('isValid')->willReturn(true);

        /** @var ReadableSpanInterface $span */
        $span = $this->builder
            ->setSpanKind(SpanKind::KIND_CLIENT)
            ->setAttributes(['foo' => 'bar'])
            ->addLink($linkContext, ['link-attr' => 'link-val'])
            ->setStartTimestamp(123456)
            ->startSpan();

        $this->assertSame(self::TRACE_ID, $span->toSpanData()->getTraceId());
        $this->assertSame(self::SPAN_ID, $span->toSpanData()->getSpanId());
        $this->assertSame(123456, $span->toSpanData()->getStartEpochNanos());
        $this->assertCount(1, $span->toSpanData()->getLinks());
    }

    public function test_start_span_keeps_trace_random_flag(): void
    {
        $this->sampler->method('shouldSample')->willReturn(new SamplingResult(SamplingResult::DROP));
        $this->idGenerator->method('generateSpanId')->willReturn(self::SPAN_ID);

        $parent = SpanContext::create('4bf92f3577b34da6a3ce929d0e0e4736', '00f067aa0ba902b7', TraceFlags::SAMPLED | TraceFlags::RANDOM);
        $span = $this->builder
            ->setParent(Span::wrap($parent)->storeInContext(Context::getCurrent()))
            ->startSpan();

        $this->assertSame(TraceFlags::RANDOM, $span->getContext()->getTraceFlags());
    }

    /**
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.61.0/specification/trace/sdk.md#idgenerator-randomness-1
     */
    public function test_root_span_without_random_trace_id_generator_does_not_set_random_flag(): void
    {
        $this->sampler->method('shouldSample')->willReturn(new SamplingResult(SamplingResult::RECORD_AND_SAMPLE));
        $this->idGenerator->method('generateTraceId')->willReturn(self::TRACE_ID);
        $this->idGenerator->method('generateSpanId')->willReturn(self::SPAN_ID);

        $span = $this->builder->setParent(false)->startSpan();

        $this->assertSame(TraceFlags::SAMPLED, $span->getContext()->getTraceFlags());
    }

    /**
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.61.0/specification/trace/sdk.md#random-trace-flag
     */
    public function test_root_span_with_random_trace_id_generator_sets_random_flag(): void
    {
        $this->sampler->method('shouldSample')->willReturn(new SamplingResult(SamplingResult::RECORD_AND_SAMPLE));
        $idGenerator = $this->createMock(RandomTraceIdGeneratorInterface::class);
        $idGenerator->method('generateTraceId')->willReturn(self::TRACE_ID);
        $idGenerator->method('generateSpanId')->willReturn(self::SPAN_ID);

        $span = $this->createBuilder($idGenerator)->setParent(false)->startSpan();

        $this->assertSame(TraceFlags::SAMPLED | TraceFlags::RANDOM, $span->getContext()->getTraceFlags());
    }

    /**
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.61.0/specification/trace/sdk.md#random-trace-flag
     */
    public function test_child_span_with_random_trace_id_generator_keeps_parent_flags(): void
    {
        $this->sampler->method('shouldSample')->willReturn(new SamplingResult(SamplingResult::RECORD_AND_SAMPLE));
        $idGenerator = $this->createMock(RandomTraceIdGeneratorInterface::class);
        $idGenerator->method('generateSpanId')->willReturn(self::SPAN_ID);

        $parent = SpanContext::create('4bf92f3577b34da6a3ce929d0e0e4736', '00f067aa0ba902b7', TraceFlags::SAMPLED);
        $span = $this->createBuilder($idGenerator)
            ->setParent(Span::wrap($parent)->storeInContext(Context::getCurrent()))
            ->startSpan();

        $this->assertSame(TraceFlags::SAMPLED, $span->getContext()->getTraceFlags());
    }

    /**
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.63.0/specification/trace/sdk.md#sdk-span-creation
     */
    #[DataProvider('validSpanTypeProvider')]
    public function test_start_span_with_valid_span_type(string $spanType): void
    {
        $this->sampler->method('shouldSample')->willReturn(new SamplingResult(SamplingResult::RECORD_AND_SAMPLE));
        $this->logger->expects($this->never())->method('log');

        $span = $this->builder->setSpanType($spanType)->startSpan();

        $this->assertInstanceOf(ReadableSpanInterface::class, $span);
        $this->assertSame($spanType, $span->getSpanType());
        $this->assertSame($spanType, $span->toSpanData()->getSpanType());
    }

    public static function validSpanTypeProvider(): iterable
    {
        yield 'valid' => ['http.client'];
        yield '255 characters' => [str_repeat('a', 255)];
    }

    /**
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.63.0/specification/trace/sdk.md#sdk-span-creation
     */
    #[DataProvider('invalidSpanTypeProvider')]
    public function test_start_span_with_invalid_span_type_logs_error_and_has_no_type(string $spanType): void
    {
        $this->sampler->method('shouldSample')->willReturn(new SamplingResult(SamplingResult::RECORD_AND_SAMPLE));
        $this->logger
            ->expects($this->once())
            ->method('log')
            ->with(LogLevel::ERROR, $this->anything(), $this->callback(fn (array $context): bool => $context['span_type'] === $spanType));

        $span = $this->builder->setSpanType($spanType)->startSpan();

        $this->assertInstanceOf(ReadableSpanInterface::class, $span);
        $this->assertSame('', $span->getSpanType());
        $this->assertSame('', $span->toSpanData()->getSpanType());
    }

    public static function invalidSpanTypeProvider(): iterable
    {
        yield 'invalid characters' => ['http client'];
        yield 'trailing newline' => ["http.client\n"];
        yield 'leading digit' => ['1http.client'];
        yield '256 characters' => [str_repeat('a', 256)];
    }

    /**
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.63.0/specification/trace/api.md#span-type
     */
    public function test_start_span_with_empty_span_type_has_no_type_and_logs_nothing(): void
    {
        $this->sampler->method('shouldSample')->willReturn(new SamplingResult(SamplingResult::RECORD_AND_SAMPLE));
        $this->logger->expects($this->never())->method('log');

        $span = $this->builder->setSpanType('')->startSpan();

        $this->assertInstanceOf(ReadableSpanInterface::class, $span);
        $this->assertSame('', $span->getSpanType());
        $this->assertSame('', $span->toSpanData()->getSpanType());
    }

    private function createBuilder(IdGeneratorInterface $idGenerator): SpanBuilder
    {
        $attributesFactory = $this->createMock(AttributesFactoryInterface::class);
        $sharedState = new TracerSharedState(
            $idGenerator,
            $this->createStub(ResourceInfo::class),
            new SpanLimits($attributesFactory, $attributesFactory, $attributesFactory, 10, 10),
            $this->sampler,
            [$this->spanProcessor]
        );

        return new SpanBuilder(
            'foo',
            new InstrumentationScope('s', '1.0', null, $this->createStub(AttributesInterface::class)),
            $sharedState,
        );
    }
}
