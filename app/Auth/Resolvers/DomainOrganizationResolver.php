<?php

declare(strict_types=1);

namespace App\Auth\Resolvers;

use App\Auth\Contracts\OrganizationResolver;
use App\Enums\DomainPurpose;
use App\Enums\HostKind;
use App\Enums\KnownFeatures;
use App\Models\Organization;
use App\Models\OrganizationDomain;
use App\Models\User;
use App\Support\HostClassifier;
use App\Support\RowSecurity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Laravel\Pennant\Feature;

/**
 * A superset of the other host-based resolvers. An apex host defers to the
 * session, an organization subdomain to the slug, and a custom host to a
 * verified `host` claim. A host nobody verified resolves to nothing.
 */
final readonly class DomainOrganizationResolver implements OrganizationResolver
{
    private const int CACHE_SECONDS = 60;

    /**
     * The organization that holds the host as a verified `host` claim. Only a
     * hit is cached, so a host that has just been verified resolves at once.
     */
    public static function verifiedOrganizationId(string $host): ?string
    {
        $host = self::normalize($host);
        $key = self::cacheKey($host);

        $cached = Cache::get($key);

        if (is_string($cached)) {
            return $cached;
        }

        // Cross-organization on purpose: a request host names its organization
        // before anyone is signed in, so there is no organization to scope to.
        $claim = RowSecurity::bypass(fn (): ?OrganizationDomain => OrganizationDomain::withoutOrganizationScope()
            ->where('domain', $host)
            ->where('purpose', DomainPurpose::Host)
            ->whereNotNull('verified_at')
            ->first());

        if (! $claim instanceof OrganizationDomain) {
            return null;
        }

        Cache::put($key, $claim->organization_id, self::CACHE_SECONDS);

        return $claim->organization_id;
    }

    /**
     * Drops the cached answer for a host whose claim was removed or lost its
     * verification, so it stops resolving now rather than within a minute.
     */
    public static function forget(string $host): void
    {
        Cache::forget(self::cacheKey(self::normalize($host)));
    }

    public function resolve(Request $request): ?Organization
    {
        $host = self::normalize($request->getHost());

        switch (resolve(HostClassifier::class)->classify($host)) {
            case HostKind::Apex:
                return new SessionOrganizationResolver()->resolve($request);
            case HostKind::OrganizationSubdomain:
                return new SubdomainOrganizationResolver()->resolve($request);
            case HostKind::CustomDomain:
                break;
            default:
                return null;
        }

        $user = $request->user();
        $organizationId = self::verifiedOrganizationId($host);

        if (! $user instanceof User || $organizationId === null) {
            return null;
        }

        $organization = Organization::query()->find($organizationId);

        if (! $organization instanceof Organization || ! $user->belongsToOrganization($organization)) {
            return null;
        }

        // A plan without custom domains stops answering on its hosts; the claim stays on file.
        return Feature::for($organization)->active(KnownFeatures::CustomDomains->value) ? $organization : null;
    }

    private static function cacheKey(string $host): string
    {
        return 'org-host:'.hash('sha256', $host);
    }

    private static function normalize(string $host): string
    {
        return mb_rtrim(Str::lower($host), '.');
    }
}
