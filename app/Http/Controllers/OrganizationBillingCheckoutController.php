<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\StartBillingCheckout;
use App\Billing\Plan;
use App\Billing\PlanCatalog;
use App\Http\Controllers\Concerns\ResolvesBillableOrganization;
use App\Http\Requests\StartBillingCheckoutRequest;
use App\Models\User;
use App\Support\OrganizationContext;
use Illuminate\Container\Attributes\CurrentUser;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * The hop to Stripe's hosted Checkout. The return URL is the billing page's own
 * named route, never request input.
 */
final readonly class OrganizationBillingCheckoutController
{
    use ResolvesBillableOrganization;

    public function store(StartBillingCheckoutRequest $request, OrganizationContext $context, #[CurrentUser] User $user, StartBillingCheckout $action): Response
    {
        $organization = $this->billable($context);

        /** @var 'monthly'|'yearly' $interval */
        $interval = $request->string('interval')->value();
        $plan = resolve(PlanCatalog::class)->find($request->string('plan')->value());
        assert($plan instanceof Plan);

        return Inertia::location($action->handle($organization, $user, $plan, $interval, route('organization-billing.show')));
    }
}
