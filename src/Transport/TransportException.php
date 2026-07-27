<?php

declare(strict_types=1);

namespace RideBuilder\Affiliate\Transport;

/** A network-level failure (connect/DNS/timeout). Always treated as retryable by the client. */
final class TransportException extends \Exception
{
}
