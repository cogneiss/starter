<?php

declare(strict_types=1);

namespace App\Http\Controllers\Concerns;

use App\Billing\CurrentPlan;
use App\Models\Organization;
use App\Support\OrganizationContext;
use Illuminate\Support\Facades\Gate;

trait ResolvesBillableOrganization
{
    /**
     * The bound organization, once billing applies to it and the caller holds
     * both gates: the organization is the caller's and `billing.manage`. Billing
     * switched off, or a personal organization, is a 404.
     */
    private function billable(OrganizationContext $context): Organization
    {
        $organization = $context->get();
        assert($organization instanceof Organization);

        abort_unless(resolve(CurrentPlan::class)->billable($organization), 404);

        Gate::authorize('manageBilling', $organization);

        return $organization;
    }
}
