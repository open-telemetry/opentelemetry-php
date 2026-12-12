<?php

declare(strict_types=1);

namespace OpenTelemetry\API\Instrumentation\Configuration\General\Config;

/**
 * Provides `instrumentation/development.general.messaging`.
 *
 * @internal
 */
final class MessagingConfigProvider extends SemconvOnlyConfigProvider
{
    #[\Override]
    protected function name(): string
    {
        return 'messaging';
    }
}
