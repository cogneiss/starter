<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Billing\CreditPack;
use App\Billing\CreditPackCatalog;
use App\Billing\Plan;
use App\Billing\PlanCatalog;
use App\Billing\TrialEligibility;
use App\Data\BillingAutoTopUpData;
use App\Data\BillingCreditPackData;
use App\Data\BillingPlanData;
use App\Data\BillingSummaryData;
use App\Http\Controllers\Concerns\ResolvesBillableOrganization;
use App\Support\OrganizationContext;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The billing settings page. Billing switched off, or a personal organization,
 * is a 404; the hops to Stripe are the checkout and portal controllers.
 */
final readonly class OrganizationBillingController
{
    use ResolvesBillableOrganization;

    public function show(OrganizationContext $context, TrialEligibility $trials): Response
    {
        $organization = $this->billable($context);
        $plans = collect(resolve(PlanCatalog::class)->all())->filter(fn (Plan $plan): bool => $plan->purchasable());
        $eligible = $trials->forPlans($organization, $plans->all());

        return Inertia::render('organization-billing/show', [
            'summary' => BillingSummaryData::fromOrganization($organization),
            'plans' => $plans
                ->map(fn (Plan $plan): BillingPlanData => BillingPlanData::fromPlan($plan, $eligible[$plan->key]))
                ->values()
                ->all(),
            'creditPacks' => collect(resolve(CreditPackCatalog::class)->all())
                ->map(fn (CreditPack $pack): BillingCreditPackData => BillingCreditPackData::fromPack($pack))
                ->values()
                ->all(),
            'autoTopUp' => BillingAutoTopUpData::current(),
        ]);
    }
}
