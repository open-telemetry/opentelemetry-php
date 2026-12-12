<?php

declare(strict_types=1);

namespace OpenTelemetry\Tests\Unit\SDK\Common\Configuration\Resolver;

use OpenTelemetry\SDK\Common\Configuration\Defaults;
use OpenTelemetry\SDK\Common\Configuration\Resolver\CompositeResolver;
use OpenTelemetry\SDK\Common\Configuration\Resolver\ResolverInterface;
use OpenTelemetry\SDK\Common\Configuration\Resolver\SdkConfigurationResolver;
use OpenTelemetry\SDK\Common\Configuration\Variables;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @psalm-suppress UndefinedInterfaceMethod
 */
#[CoversClass(CompositeResolver::class)]
class CompositeResolverTest extends TestCase
{
    private ResolverInterface $one;
    private ResolverInterface $two;
    private CompositeResolver $resolver;

    #[\Override]
    public function setUp(): void
    {
        $this->one = $this->createMock(ResolverInterface::class);
        $this->two = $this->createMock(ResolverInterface::class);
        $this->resolver = new CompositeResolver([$this->one, $this->two]);
    }

    public function test_get_instance(): void
    {
        $instance = CompositeResolver::instance();
        $this->assertGreaterThanOrEqual(1, count($instance->getResolvers()));
    }

    public function test_has_variable(): void
    {
        $this->one->expects($this->once())->method('hasVariable')->willReturn(false);
        $this->two->expects($this->once())->method('hasVariable')->willReturn(true);

        $this->assertTrue($this->resolver->hasVariable('OTEL_FOO'));
    }

    public function test_not_has_variable(): void
    {
        $this->one->expects($this->once())->method('hasVariable')->willReturn(false);
        $this->two->expects($this->once())->method('hasVariable')->willReturn(false);

        $this->assertFalse($this->resolver->hasVariable('OTEL_FOO'));
    }

    public function test_resolve_when_has_variable(): void
    {
        $var = 'OTEL_FOO';
        $this->one->method('hasVariable')->willReturn(false);
        $this->two->method('hasVariable')->willReturn(true);
        $this->two
            ->expects($this->once())
            ->method('retrieveValue')
            ->with($var)
            ->willReturn('foo');

        $this->assertSame('foo', $this->resolver->resolve($var));
    }

    public function test_values_returns_the_value_of_each_resolver_that_has_the_variable(): void
    {
        $three = $this->createMock(ResolverInterface::class);
        $this->one->method('hasVariable')->willReturn(true);
        $this->one->method('retrieveValue')->willReturn('-1');
        $this->two->method('hasVariable')->willReturn(false);
        $this->two->expects($this->never())->method('retrieveValue');
        $three->method('hasVariable')->willReturn(true);
        $three->method('retrieveValue')->willReturn('500');
        $this->resolver->addResolver($three);

        $this->assertSame(['-1', '500'], iterator_to_array($this->resolver->values('OTEL_FOO'), false));
    }

    public function test_values_returns_each_value_of_an_sdk_configuration_resolver(): void
    {
        $sdkConfiguration = $this->createMock(SdkConfigurationResolver::class);
        $sdkConfiguration->method('values')->willReturn(['-1', '500']);
        $sdkConfiguration->expects($this->never())->method('retrieveValue');

        $this->assertSame(['-1', '500'], iterator_to_array((new CompositeResolver([$sdkConfiguration]))->values('OTEL_FOO'), false));
    }

    public function test_resolve_uses_default_when_not_empty(): void
    {
        $this->one->method('hasVariable')->willReturn(false);
        $this->two->method('hasVariable')->willReturn(false);

        $this->assertSame('foo', $this->resolver->resolve(Variables::OTEL_EXPORTER_OTLP_PROTOCOL, 'foo'));
    }

    #[DataProvider('emptyProvider')]
    public function test_resolve_uses_library_default_when_empty(?string $value): void
    {
        $this->one->method('hasVariable')->willReturn(false);
        $this->two->method('hasVariable')->willReturn(false);

        $this->assertSame(Defaults::OTEL_EXPORTER_OTLP_PROTOCOL, $this->resolver->resolve(Variables::OTEL_EXPORTER_OTLP_PROTOCOL, $value));
    }

    public static function emptyProvider(): array
    {
        return [
            [''],
            [null],
        ];
    }
}
