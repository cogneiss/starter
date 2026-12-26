<?php

declare(strict_types=1);

namespace App\Billing;

use App\Models\Organization;
use Carbon\CarbonInterface;

/**
 * Counts what one meter bills for. A new meter is a class that implements this
 * and a `source` entry in config/billing.php.
 */
interface UsageMeter
{
    /**
     * Units used in the window; `$from` is inclusive and `$until` exclusive, so
     * two windows that meet never count an instant twice.
     */
    public function count(Organization $organization, CarbonInterface $from, CarbonInterface $until): int;
}
