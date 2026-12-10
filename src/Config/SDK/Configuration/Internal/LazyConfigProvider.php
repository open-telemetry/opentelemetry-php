<?php

declare(strict_types=1);

namespace OpenTelemetry\Config\SDK\Configuration\Internal;

use Closure;
use OpenTelemetry\API\Configuration\ConfigProperties;
use OpenTelemetry\API\Configuration\ConfigProviderInterface;
use OpenTelemetry\API\Configuration\Noop\NoopConfigProperties;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;
use function sprintf;
use Throwable;

/**
 * Processes the instrumentation configuration on first read, so building the SDK costs nothing
 * for it, and an invalid node costs only the instrumentation configuration.
 *
 * @internal
 */
final class LazyConfigProvider implements ConfigProviderInterface
{
    private ?ConfigProperties $instrumentationConfig = null;

    /**
     * @param Closure(): ConfigProperties $factory
     */
    public function __construct(
        private readonly Closure $factory,
        private readonly LoggerInterface $logger,
    ) {
    }

    #[\Override]
    public function getInstrumentationConfig(): ConfigProperties
    {
        if ($this->instrumentationConfig === null) {
            try {
                $this->instrumentationConfig = ($this->factory)();
            } catch (Throwable $t) {
                $this->logger->log(LogLevel::WARNING, sprintf('Error during opentelemetry initialization: %s', $t->getMessage()), ['exception' => $t]);
                $this->instrumentationConfig = new NoopConfigProperties();
            }
        }

        return $this->instrumentationConfig;
    }
}
