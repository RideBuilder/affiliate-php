<?php

declare(strict_types=1);

namespace RideBuilder\Affiliate;

/** Result of register() — the stable integration id and status. */
final class RegisterResult
{
    public function __construct(
        public readonly string $integrationId,
        public readonly string $status,
    ) {
    }
}
