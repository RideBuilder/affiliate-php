<?php

declare(strict_types=1);

namespace RideBuilder\Affiliate;

/** Result of a postback. A 202 means received, not yet validated — RideBuilder validates asynchronously. */
final class PostbackResult
{
    public function __construct(
        public readonly bool $accepted,
        public readonly int $status,
    ) {
    }
}
