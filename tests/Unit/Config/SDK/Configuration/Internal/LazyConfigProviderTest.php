<?php

declare(strict_types=1);

namespace OpenTelemetry\Tests\Unit\Config\SDK\Configuration\Internal;

use Exception;
use OpenTelemetry\API\Configuration\ConfigProperties;
use OpenTelemetry\API\Configuration\Noop\NoopConfigProperties;
use OpenTelemetry\Config\SDK\Configuration\Internal\LazyConfigProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;
use Psr\Log\NullLogger;

#[CoversClass(LazyConfigProvider::class)]
final class LazyConfigProviderTest extends TestCase
{
    public function test_factory_is_called_once(): void
    {
        $configProperties = $this->createStub(ConfigProperties::class);
        $calls = 0;
        $provider = new LazyConfigProvider(static function () use ($configProperties, &$calls): ConfigProperties {
            $calls++;

            return $configProperties;
        }, new NullLogger());

        $this->assertSame($configProperties, $provider->getInstrumentationConfig());
        $this->assertSame($configProperties, $provider->getInstrumentationConfig());
        $this->assertSame(1, $calls);
    }

    public function test_factory_is_not_called_until_read(): void
    {
        $called = false;
        $provider = new LazyConfigProvider(static function () use (&$called): ConfigProperties {
            $called = true;

            return new NoopConfigProperties();
        }, new NullLogger());

        $this->assertFalse($called);
        $this->assertInstanceOf(NoopConfigProperties::class, $provider->getInstrumentationConfig());
    }

    public function test_failing_factory_logs_warning_and_returns_noop(): void
    {
        $exception = new Exception('kaboom');
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('log')->with(
            LogLevel::WARNING,
            'Error during opentelemetry initialization: kaboom',
            ['exception' => $exception],
        );
        $provider = new LazyConfigProvider(static fn (): ConfigProperties => throw $exception, $logger);

        $this->assertInstanceOf(NoopConfigProperties::class, $provider->getInstrumentationConfig());
    }

    public function test_failing_factory_is_not_called_again(): void
    {
        $calls = 0;
        $provider = new LazyConfigProvider(static function () use (&$calls): ConfigProperties {
            $calls++;

            throw new Exception('kaboom');
        }, new NullLogger());

        $first = $provider->getInstrumentationConfig();

        $this->assertSame($first, $provider->getInstrumentationConfig());
        $this->assertSame(1, $calls);
    }
}
