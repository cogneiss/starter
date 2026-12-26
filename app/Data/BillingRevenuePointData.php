<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One chart point: a day, or a month of days summed. The label is the date
 * (`Y-m-d`) or the month (`Y-m`). Amounts are micros.
 */
#[TypeScript('BillingRevenuePoint')]
final class BillingRevenuePointData extends Data
{
    public function __construct(
        public string $label,
        public int $mrrMicros,
        public int $newMicros,
        public int $expansionMicros,
        public int $contractionMicros,
        public int $churnedMicros,
    ) {}
}
