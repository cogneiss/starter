<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Data\SeatUsageData;
use App\Models\Organization;

/**
 * A seat guard that can say how full the organization is, for screens that show
 * seats used against the limit. A guard without a limit does not implement it.
 */
interface ReportsSeatUsage
{
    /**
     * Null when the organization's plan has no seat limit.
     */
    public function usage(Organization $organization): ?SeatUsageData;
}
