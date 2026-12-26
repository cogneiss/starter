<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\UsageReport;
use App\Models\User;
use App\Support\OrganizationContext;

/**
 * Usage reports are written only by `billing:report-usage`, so there is nothing
 * to authorize beyond reading them.
 */
final readonly class UsageReportPolicy
{
    public function __construct(private OrganizationContext $context) {}

    public function viewAny(User $user): bool
    {
        return $this->context->id() !== null && $user->can('billing.manage');
    }

    public function view(User $user, UsageReport $report): bool
    {
        return $this->context->id() === $report->organization_id && $user->can('billing.manage');
    }
}
