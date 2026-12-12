<?php

declare(strict_types=1);

namespace OpenTelemetry\API\Instrumentation\Configuration\General\Config;

/**
 * Provides `instrumentation/development.general.rpc`.
 *
 * @internal
 */
final class RpcConfigProvider extends SemconvOnlyConfigProvider
{
    #[\Override]
    protected function name(): string
    {
        return 'rpc';
    }
}
