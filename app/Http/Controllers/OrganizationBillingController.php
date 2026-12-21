<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\OpenBillingPortal;
use App\Actions\StartBillingCheckout;
use App\Billing\CurrentPlan;
use App\Billing\Plan;
use App\Billing\PlanCatalog;
use App\Data\BillingPlanData;
use App\Data\BillingSummaryData;
use App\Http\Requests\StartBillingCheckoutRequest;
use App\Models\Organization;
use App\Models\User;
use App\Support\OrganizationContext;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * The billing settings page and the two hops to Stripe. Billing switched off,
 * or a personal organization, is a 404. The return URL is always the page's
 * own named route, never request input.
 */
final readonly class OrganizationBillingController
{
    public function show(OrganizationContext $context): Response
    {
        $organization = $this->billable($context);

        return Inertia::render('organization-billing/show', [
            'summary' => BillingSummaryData::fromOrganization($organization),
            'plans' => collect(resolve(PlanCatalog::class)->all())
                ->filter(fn (Plan $plan): bool => array_filter($plan->stripePrices) !== [])
                ->map(fn (Plan $plan): BillingPlanData => BillingPlanData::fromPlan($plan))
                ->values()
                ->all(),
        ]);
    }

    public function checkout(StartBillingCheckoutRequest $request, OrganizationContext $context, #[CurrentUser] User $user, StartBillingCheckout $action): SymfonyResponse
    {
        $organization = $this->billable($context);

        /** @var 'monthly'|'yearly' $interval */
        $interval = $request->string('interval')->value();
        $plan = resolve(PlanCatalog::class)->find($request->string('plan')->value());
        assert($plan instanceof Plan);

        return Inertia::location($action->handle($organization, $user, $plan, $interval, route('organization-billing.show')));
    }

    public function portal(OrganizationContext $context, #[CurrentUser] User $user, OpenBillingPortal $action): SymfonyResponse
    {
        $organization = $this->billable($context);

        return Inertia::location($action->handle($organization, $user, route('organization-billing.show')));
    }

    /**
     * The bound organization, once billing applies to it and the caller holds
     * both gates: the organization is the caller's and `billing.manage`.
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
