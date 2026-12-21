<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Actions\ResolveBillingStanding;
use App\Enums\BillingStanding;
use App\Support\OrganizationContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Past its grace period, an organization with an unpaid subscription is
 * read-only: reads pass, writes get a 402 on the API and a redirect to the
 * billing page on the web. Billing, sign-out, the Stripe webhook and every write
 * that belongs to the person rather than the organization (switching or leaving
 * it, creating another, impersonation exit, password, profile, two-factor,
 * passkeys, sessions, locale, notifications) stay open, so a member of a
 * restricted organization can still get out of it or pay their way out.
 */
final readonly class EnsureOrganizationInGoodStanding
{
    public const string CODE = 'billing_restricted';

    private const array SAFE_METHODS = ['GET', 'HEAD', 'OPTIONS'];

    private const array OPEN_PATHS = ['settings/billing', 'settings/billing/*', 'stripe/webhook', 'logout', 'user', 'broadcasting/auth'];

    private const array OPEN_ROUTES = [
        'organization-switch.*',
        'organization.store',
        'organization-leave.*',
        'organization-join.*',
        'organization-invitation-acceptance.*',
        'user-impersonation.destroy',
        'password.*',
        'user-profile.*',
        'member-avatar.*',
        'gdpr-export.*',
        'two-factor.*',
        'passkey.*',
        'browser-session.*',
        'user-locale.*',
        'user-notification-preference.*',
        'notification.*',
        'announcement.dismiss',
    ];

    public function __construct(private OrganizationContext $context, private ResolveBillingStanding $standing) {}

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (in_array($request->method(), self::SAFE_METHODS, true) || $request->is(...self::OPEN_PATHS) || $request->routeIs(...self::OPEN_ROUTES)) {
            return $next($request);
        }

        if ($this->standing->handle($this->context->get()) !== BillingStanding::Restricted) {
            return $next($request);
        }

        if ($request->is('api/*')) {
            return response()->json([
                'message' => __('ui.billing_standing.restricted'),
                'code' => self::CODE,
            ], 402);
        }

        return to_route('organization-billing.show');
    }
}
