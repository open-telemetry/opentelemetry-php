<?php

declare(strict_types=1);

namespace OpenTelemetry\Tests\Unit\Config\SDK\Configuration\Internal;

use OpenTelemetry\API\Configuration\Context;
use OpenTelemetry\Config\SDK\Configuration\Internal\SkippedComponentPlugin;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;
use function serialize;
use function str_replace;
use function unserialize;

#[CoversClass(SkippedComponentPlugin::class)]
final class SkippedComponentPluginTest extends TestCase
{
    public function test_logs_at_the_given_level(): void
    {
        (new SkippedComponentPlugin('php', 'slim', [], LogLevel::DEBUG))->create($this->contextExpecting(LogLevel::DEBUG));
    }

    /**
     * Without debug, a cache is not checked for freshness, so one written by an older release is
     * loaded as-is.
     */
    public function test_cache_without_a_log_level_logs_a_warning(): void
    {
        $property = serialize("\0" . SkippedComponentPlugin::class . "\0logLevel") . serialize(LogLevel::WARNING);
        $cache = str_replace([$property, '":4:{'], ['', '":3:{'], serialize(new SkippedComponentPlugin('php', 'slim', [])));
        $this->assertStringNotContainsString('logLevel', $cache);

        $plugin = unserialize($cache);
        $this->assertInstanceOf(SkippedComponentPlugin::class, $plugin);
        $plugin->create($this->contextExpecting(LogLevel::WARNING));
    }

    private function contextExpecting(string $level): Context
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('log')->with($level, $this->stringContains('Ignoring "php" entry "slim"'));

        return (new Context())->withLogger($logger);
    }
}
