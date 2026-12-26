<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * The platform's revenue now. Amounts are micros; a churn rate is null while
 * there is under 30 days of snapshots, never 0.
 */
#[TypeScript('BillingRevenue')]
final class BillingRevenueData extends Data
{
    public function __construct(
        public string $currency,
        public int $mrrMicros,
        public int $payingSubscriptions,
        public int $trialingSubscriptions,
        public int $unpricedSubscriptions,
        public ?float $customerChurnRate,
        public ?float $revenueChurnRate,
    ) {}
}
