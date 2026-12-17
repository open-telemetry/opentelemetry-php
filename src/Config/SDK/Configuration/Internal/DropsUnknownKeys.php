<?php

declare(strict_types=1);

namespace OpenTelemetry\Config\SDK\Configuration\Internal;

/**
 * A root component that decides, per parse, whether unknown keys are dropped rather than
 * rejected. Roots without it stay strict.
 *
 * @internal
 */
interface DropsUnknownKeys
{
    /**
     * @param array $configs the unprocessed configs, before environment variable substitution
     */
    public function dropsUnknownKeys(array $configs): bool;
}
