<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Actions\StopImpersonation;
use App\Models\SupportAccessGrant;
use App\Support\Impersonation;
use App\Support\OrganizationContext;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * When a customer grant is required, an impersonation lives only as long as
 * the grant that opened it: expired, revoked, or a session that moved to an
 * organization the grant does not cover ends the impersonation on the next
 * request. It runs after ResolveOrganization and compares the grant with the
 * organization the request is acting in, so a subdomain or header that names
 * another organization than the user's current one is covered as well.
 */
final readonly class EndImpersonationWithoutGrant
{
    public function __construct(
        private Impersonation $impersonation,
        private StopImpersonation $stop,
        private OrganizationContext $context,
    ) {}

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->impersonation->active() || ! config()->boolean('impersonation.require_customer_grant')) {
            return $next($request);
        }

        if ($this->coversSession()) {
            return $next($request);
        }

        $this->stop->handle();

        Inertia::flash('toast', [
            'type' => 'error',
            'message' => __('Impersonation ended: the support access grant is no longer active.'),
        ]);

        return to_route('dashboard');
    }

    private function coversSession(): bool
    {
        $grant = $this->impersonation->log()?->supportAccessGrant;

        return $grant instanceof SupportAccessGrant
            && $grant->isActive()
            && $grant->organization_id === $this->context->id();
    }
}
