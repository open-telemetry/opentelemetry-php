<?php

declare(strict_types=1);

namespace OpenTelemetry\SDK\Common\Export;

interface PartialSuccessInterface
{
    /**
     * The number of items the receiver rejected in the most recent `export()`, or 0 without a partial success.
     * Only valid right after awaiting the future of that export.
     */
    public function getLastRejectedCount(): int;
}
