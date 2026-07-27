<?php

declare(strict_types=1);

namespace RideBuilder\Affiliate;

/** Result of a liveness call (healthCheck / verify / heartbeat). */
final class HealthResult
{
    public function __construct(
        public readonly bool $ok,
        public readonly int $status,
    ) {
    }
}
