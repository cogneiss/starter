<?php

declare(strict_types=1);

namespace App\Billing;

/**
 * The catalog plan a subscription is billed on, with the price and seat
 * quantity it was found through.
 */
final readonly class PlanLine
{
    public function __construct(
        public Plan $plan,
        public string $interval,
        public string $price,
        public int $quantity,
    ) {}
}
