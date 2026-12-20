<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Organization;
use App\Support\OrganizationContext;
use App\Support\OrganizationNetworkPolicy;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Refuses a request from outside the organization's allowed IP ranges with a
 * 403. Not a 404: the caller is a member and knows the organization exists.
 * Super-admins are not exempt. The routes a person needs to leave, switch
 * organization or repair their own account stay reachable, so no one is ever
 * locked out of their account.
 */
final readonly class EnforceOrganizationNetworkPolicy
{
    /** Route names reachable from any address. */
    public const array EXEMPT_ROUTES = [
        'logout',
        'organization-switch.update',
        'organization-leave.store',
        'organization.create',
        'organization.store',
        'user-profile.*',
        'password.*',
        'two-factor.*',
        'passkey.*',
        'verification.*',
    ];

    public function __construct(
        private OrganizationContext $context,
        private OrganizationNetworkPolicy $policy,
    ) {}

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $organization = $this->context->get();

        if (! $organization instanceof Organization || ! $this->policy->restricts($organization)) {
            return $next($request);
        }

        if ($request->routeIs(...self::EXEMPT_ROUTES)) {
            return $next($request);
        }

        abort_unless($this->policy->allows($organization, $request->ip()), 403, __('Your network is not allowed to reach this organization.'));

        return $next($request);
    }
}
