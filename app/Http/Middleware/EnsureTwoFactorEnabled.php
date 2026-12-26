<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Organization;
use App\Models\User;
use App\Support\Impersonation;
use App\Support\OrganizationContext;
use App\Support\TwoFactorPolicy;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Holds a member inside the two-factor setup screen while their organization
 * requires two-factor authentication and they have not confirmed it yet.
 *
 * A grace period (`organizations.two_factor_grace_days`) lets the member keep
 * working until their deadline. The setup, verification, logout, switch and
 * leave routes stay reachable: locking somebody
 * out of the screen that fixes the problem locks them out of the account.
 */
final readonly class EnsureTwoFactorEnabled
{
    public function __construct(
        private OrganizationContext $context,
        private Impersonation $impersonation,
        private TwoFactorPolicy $policy,
    ) {}

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($this->needsTwoFactor($request) && ! $this->isEscapeHatch($request)) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => __('Your organization requires two-factor authentication.'),
            ]);

            return to_route('two-factor.show');
        }

        return $next($request);
    }

    private function needsTwoFactor(Request $request): bool
    {
        $organization = $this->context->get();
        $user = $request->user();

        if (! $organization instanceof Organization || ! $user instanceof User
            || $user->hasEnabledTwoFactorAuthentication() || $this->impersonation->active()
            || ! $this->policy->applies($user, $organization)) {
            return false;
        }

        $this->policy->startGrace($user, $organization);

        $deadline = $this->policy->deadline($user, $organization);

        return ! $deadline instanceof CarbonInterface || ! $deadline->isFuture();
    }

    /**
     * The routes a member has to keep reaching to satisfy the requirement.
     */
    private function isEscapeHatch(Request $request): bool
    {
        return $request->routeIs('two-factor.*', 'password.confirm*', 'verification.*', 'logout', 'organization-switch.update', 'organization-leave.store', 'user.destroy', 'gdpr-export.*');
    }
}
