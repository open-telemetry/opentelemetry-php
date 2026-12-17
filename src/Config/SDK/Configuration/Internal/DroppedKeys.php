<?php

declare(strict_types=1);

namespace OpenTelemetry\Config\SDK\Configuration\Internal;

/**
 * Context extension naming the keys dropped while parsing the configuration being created.
 *
 * @internal
 */
final class DroppedKeys
{
    /**
     * @param non-empty-list<string> $paths
     */
    public function __construct(
        public readonly array $paths,
    ) {
    }
}
