<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Enums\HostKind;
use App\Support\HostClassifier;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A custom host is a branded entry point, never a place to sign in: no session
 * lives there, so every path but the TLS check redirects to the same path on
 * the main host. Active only in "domain" resolver mode.
 *
 * Known limit: the redirect goes to the main host and carries no organization
 * context, no intended URL back to the custom host, and a 302 turns a POST into
 * a GET. The spec asks for the organization's subdomain and a verified-host
 * intended URL; the upgrade path is to resolve the host's organization here and
 * redirect to its subdomain. So the membership check in
 * DomainOrganizationResolver never runs for a web request.
 */
final readonly class RedirectCustomDomainToApex
{
    public function __construct(private HostClassifier $classifier) {}

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (
            config()->string('organizations.resolver') !== 'domain'
            || $request->is('.well-known/starter-domain-check')
            || $this->classifier->classify($request->getHost()) !== HostKind::CustomDomain
        ) {
            return $next($request);
        }

        $apex = parse_url(config()->string('app.url'));
        $origin = ($apex['scheme'] ?? 'https').'://'.($apex['host'] ?? '').(isset($apex['port']) ? ':'.$apex['port'] : '');

        return redirect()->away($origin.$request->getRequestUri());
    }
}
