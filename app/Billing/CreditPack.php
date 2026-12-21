<?php

declare(strict_types=1);

namespace App\Billing;

/**
 * One entry of `billing.credit_packs`: a one-off AI credit top-up sold through
 * a Stripe price.
 */
final readonly class CreditPack
{
    public function __construct(
        public string $key,
        public string $name,
        public int $creditMicros,
        public string $stripePrice,
    ) {}
}
