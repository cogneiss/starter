<?php

declare(strict_types=1);

namespace App\Support;

use App\Actions\FindHomeOrganization;
use App\Enums\HostKind;
use App\Exceptions\OrganizationContextMissing;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * The answer to a request that needs an organization and has none bound: in
 * subdomain mode a member is sent to their home organization's subdomain,
 * everybody else to the screen that creates one.
 *
 * Known limit: EndImpersonationWithoutGrant runs before RequireOrganization, so
 * with nothing bound it ends a grant-backed impersonation before this redirect
 * is reached. The upgrade path is to let it wait for a bound organization.
 *
 * Known limit: with `organizations.strict` off, a route that binds a scoped
 * model with nothing bound stays a 404, because no exception is thrown to
 * answer. The upgrade path is to run this check before the bindings.
 */
final readonly class MissingOrganizationResponse
{
    /**
     * Set on a request that RequireOrganization let through.
     */
    public const string CHECKED = 'organization.checked';

    public function __construct(
        private FindHomeOrganization $homeOrganization,
        private OrganizationUrl $urls,
        private HostClassifier $classifier,
    ) {}

    public function for(Request $request): Response
    {
        $target = $this->homeUrl($request);

        if ($target === null) {
            $response = to_route('organization.create');

            // On the binding-failure path HandleInertiaRequests never runs, so
            // the 303 it would set for these verbs is set here.
            if ($request->hasHeader('X-Inertia') && in_array($request->method(), ['PUT', 'PATCH', 'DELETE'], true)) {
                $response->setStatusCode(303);
            }

            return $response;
        }

        if ($request->hasHeader('X-Inertia')) {
            return Inertia::location($target);
        }

        return redirect()->away($target, $request->isMethodSafe() ? 302 : 303);
    }

    /**
     * Whether the exception was raised with nothing bound before
     * RequireOrganization could answer, which is what a route model binding
     * does. It does not check that a binding raised it: a scoped query in any
     * middleware that runs earlier gets the same answer. Past that middleware,
     * or on a route without it, the exception stays a reported 500.
     */
    public function handles(Throwable $throwable, Request $request): bool
    {
        $route = $request->route();

        return $throwable instanceof OrganizationContextMissing
            && $route instanceof Route
            && in_array('organization', $route->gatherMiddleware(), true)
            && ! $request->attributes->has(self::CHECKED)
            && $request->user() instanceof User;
    }

    private function homeUrl(Request $request): ?string
    {
        $user = $request->user();
        $pageVisit = $request->hasHeader('X-Inertia')
            || (! $request->expectsJson() && ! $request->hasHeader('Precognition'));

        if (config('organizations.resolver') !== 'subdomain' || ! $user instanceof User || ! $pageVisit) {
            return null;
        }

        $organization = $this->homeOrganization->handle($user);

        if (! $organization instanceof Organization) {
            return null;
        }

        return $this->urls->to($organization, $this->path($request));
    }

    /**
     * A read on the main host keeps its path and query; anything else would
     * not mean the same on another host, so it goes to the dashboard.
     */
    private function path(Request $request): string
    {
        if (! $request->isMethodSafe() || $this->classifier->classify($request->getHost()) !== HostKind::Apex) {
            return route('dashboard', absolute: false);
        }

        // Not getQueryString(), which re-sorts the parameters.
        $query = $request->server->getString('QUERY_STRING');

        return $request->getPathInfo().($query === '' ? '' : '?'.$query);
    }
}
