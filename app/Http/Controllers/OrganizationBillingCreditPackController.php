<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\StartCreditPackCheckout;
use App\Billing\CreditPack;
use App\Billing\CreditPackCatalog;
use App\Http\Controllers\Concerns\ResolvesBillableOrganization;
use App\Http\Requests\StartCreditPackCheckoutRequest;
use App\Models\User;
use App\Support\OrganizationContext;
use Illuminate\Container\Attributes\CurrentUser;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * The hop to Stripe's hosted Checkout for a one-off AI credit pack. The return
 * URL is the billing page's own named route, never request input.
 */
final readonly class OrganizationBillingCreditPackController
{
    use ResolvesBillableOrganization;

    public function store(StartCreditPackCheckoutRequest $request, OrganizationContext $context, #[CurrentUser] User $user, StartCreditPackCheckout $action): Response
    {
        $organization = $this->billable($context);

        $pack = resolve(CreditPackCatalog::class)->find($request->string('pack')->value());
        assert($pack instanceof CreditPack);

        return Inertia::location($action->handle($organization, $user, $pack, route('organization-billing.show')));
    }
}
