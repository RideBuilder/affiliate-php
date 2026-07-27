<?php

declare(strict_types=1);

namespace RideBuilder\Affiliate;

/** Input to RideBuilderClient::reportCheckout. `subtotal` is in major units (e.g. 199.99), > 0, <= 2 dp. */
final class CheckoutInput
{
    public function __construct(
        public readonly string $orderId,
        public readonly string|int|float $subtotal,
        public readonly string $currency,
        public readonly string $clickId,
    ) {
    }
}
