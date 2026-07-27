<?php

declare(strict_types=1);

namespace RideBuilder\Affiliate;

/** Input to RideBuilderClient::reportReturn. `refundAmount` is in major units, > 0, <= 2 dp. */
final class ReturnInput
{
    public function __construct(
        public readonly string $returnId,
        public readonly string $orderId,
        public readonly string|int|float $refundAmount,
        public readonly string $currency,
    ) {
    }
}
