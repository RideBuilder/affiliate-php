<?php

declare(strict_types=1);

namespace RideBuilder\Affiliate;

/** Parsed `ridebuilder_attribution` cookie contents. */
final class Attribution
{
    public function __construct(
        public readonly string $clickId,
        public readonly string $ref,
        public readonly ?string $clickedAt = null,
    ) {
    }
}
