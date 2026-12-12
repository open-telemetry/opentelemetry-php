<?php

declare(strict_types=1);

namespace OpenTelemetry\API\Instrumentation\Configuration\General\Config;

/**
 * Provides `instrumentation/development.general.db`.
 *
 * @internal
 */
final class DbConfigProvider extends SemconvOnlyConfigProvider
{
    #[\Override]
    protected function name(): string
    {
        return 'db';
    }
}
