<?php

declare(strict_types=1);

namespace RideBuilder\Affiliate;

/**
 * Every failure the SDK raises. `retryable` is false for input-validation and terminal 4xx errors, true for
 * 5xx/429/network failures (surfaced only after retries are exhausted). Port of the Node RideBuilderError.
 */
final class RideBuilderException extends \Exception
{
    public function __construct(
        string $message,
        public readonly bool $retryable,
        public readonly ?int $status = null,
        public readonly ?string $errorCode = null,
    ) {
        parent::__construct($message);
    }
}
