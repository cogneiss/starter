<?php

declare(strict_types=1);

namespace App\Billing;

use App\Models\ApiRequestLog;
use App\Models\Organization;
use Carbon\CarbonInterface;

/**
 * Billable API requests: every logged request except 402, 429 and 5xx, which
 * the customer did not get value from. A remote MCP call is logged like any
 * other API request, so it is billed too. The caller binds the organization, and
 * the model's scope does the rest.
 */
final class ApiRequestMeter implements UsageMeter
{
    public function count(Organization $organization, CarbonInterface $from, CarbonInterface $until): int
    {
        return ApiRequestLog::query()
            ->where('created_at', '>=', $from)
            ->where('created_at', '<', $until)
            ->whereNotIn('status', [402, 429])
            ->where('status', '<', 500)
            ->count();
    }
}
