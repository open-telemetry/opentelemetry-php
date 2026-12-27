<?php

declare(strict_types=1);

namespace OpenTelemetry\Config\SDK\Configuration;

/**
 * Drops a component-map key with no registered provider, instead of failing the parse. Opt in with
 * `componentMap(...)->attribute(IgnoresUnknownProviders::ATTRIBUTE, true)`.
 *
 * It also drops typos, so leave it off wherever an unrecognized key should stay fatal.
 */
interface IgnoresUnknownProviders
{
    public const ATTRIBUTE = 'otel.ignore_unknown_providers';

    /** PSR-3 level a key dropped from a component map is logged at. Defaults to warning. A component list always warns. */
    public const LOG_LEVEL_ATTRIBUTE = 'otel.unknown_provider_log_level';

    public function ignoresUnknownProviders(): bool;
}
