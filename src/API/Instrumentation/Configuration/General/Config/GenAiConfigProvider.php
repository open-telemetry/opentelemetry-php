<?php

declare(strict_types=1);

namespace OpenTelemetry\API\Instrumentation\Configuration\General\Config;

/**
 * Provides `instrumentation/development.general.gen_ai`.
 *
 * @internal
 */
final class GenAiConfigProvider extends SemconvOnlyConfigProvider
{
    #[\Override]
    protected function name(): string
    {
        return 'gen_ai';
    }
}
