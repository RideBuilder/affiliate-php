<?php

declare(strict_types=1);

namespace RideBuilder\Affiliate\Transport;

/** A completed HTTP response — any status. Non-2xx is returned here, not thrown. */
final class Response
{
    public function __construct(
        public readonly int $status,
        public readonly string $body,
    ) {
    }

    /** Decode the JSON body to an associative array, or null if empty/invalid. */
    public function json(): mixed
    {
        if ($this->body === '') {
            return null;
        }
        $decoded = json_decode($this->body, true);
        if ($decoded === null && json_last_error() !== JSON_ERROR_NONE) {
            return null;
        }
        return $decoded;
    }
}
