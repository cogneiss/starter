<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Organization;
use App\Support\OrganizationContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Signs a member out of the web session after the organization's idle
 * minutes. The last-activity stamp is kept per organization, so switching
 * organization does not reset another one's clock. Tokens are not sessions,
 * so the API is not touched. The session lifetime still caps the value.
 */
final readonly class EnforceOrganizationIdleTimeout
{
    public function __construct(private OrganizationContext $context) {}

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $organization = $this->context->get();
        $minutes = $organization?->idle_timeout_minutes;

        if (! $organization instanceof Organization || $minutes === null || ! Auth::check()) {
            return $next($request);
        }

        $key = 'organization_last_activity.'.$organization->id;
        $session = $request->session();
        $lastActivity = $session->get($key);
        $limit = min($minutes, config()->integer('session.lifetime')) * 60;

        if (is_int($lastActivity) && now()->getTimestamp() - $lastActivity > $limit) {
            Auth::logout();
            $session->invalidate();
            $session->regenerateToken();

            return to_route('login')->with('status', __('You were signed out after being idle for too long.'));
        }

        if (! $this->isBackgroundTraffic($request)) {
            $session->put($key, now()->getTimestamp());
        }

        return $next($request);
    }

    /**
     * Requests the page makes by itself (a broadcast-triggered partial reload,
     * the channel authorization call) say nothing about the member being
     * there, so they must not keep an unattended tab alive. They are still
     * refused once the session has idled out.
     */
    private function isBackgroundTraffic(Request $request): bool
    {
        return $request->is('broadcasting/auth')
            || $request->headers->has('X-Inertia-Partial-Data')
            || $request->headers->has('X-Inertia-Partial-Component');
    }
}
