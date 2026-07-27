<?php

declare(strict_types=1);

namespace RideBuilder\Affiliate;

/** Shared attribution constants and the strict UUID-v4 click_id check the browser snippet also enforces. */
final class ClickId
{
    public const REF = 'ridebuilder';
    public const COOKIE_NAME = 'ridebuilder_attribution';
    public const PATTERN = '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i';

    public static function isValid(mixed $value): bool
    {
        return is_string($value) && preg_match(self::PATTERN, $value) === 1;
    }
}
