<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\OpenBillingPortal;
use App\Http\Controllers\Concerns\ResolvesBillableOrganization;
use App\Models\User;
use App\Support\OrganizationContext;
use Illuminate\Container\Attributes\CurrentUser;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * The hop to Stripe's customer portal. The return URL is the billing page's own
 * named route, never request input.
 */
final readonly class OrganizationBillingPortalController
{
    use ResolvesBillableOrganization;

    public function store(OrganizationContext $context, #[CurrentUser] User $user, OpenBillingPortal $action): Response
    {
        $organization = $this->billable($context);

        return Inertia::location($action->handle($organization, $user, route('organization-billing.show')));
    }
}
