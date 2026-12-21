<?php

declare(strict_types=1);

namespace App\Auth\Resolvers;

use App\Auth\Contracts\OrganizationResolver;
use App\Enums\HostKind;
use App\Models\Organization;
use App\Models\User;
use App\Support\HostClassifier;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Matches the host label that HostClassifier names as an organization subdomain
 * (a reserved label never is) against organizations.slug. Ships but is off by
 * default: it needs wildcard DNS and a wildcard certificate.
 */
final readonly class SubdomainOrganizationResolver implements OrganizationResolver
{
    public function resolve(Request $request): ?Organization
    {
        $host = Str::lower($request->getHost());

        if (resolve(HostClassifier::class)->classify($host) !== HostKind::OrganizationSubdomain) {
            return null;
        }

        $label = Str::before($host, '.');

        $organization = Organization::query()
            ->where('slug', $label)
            ->first();

        if (! $organization instanceof Organization) {
            return null;
        }

        $user = $request->user();

        if (! $user instanceof User) {
            return null;
        }

        return $user->belongsToOrganization($organization) ? $organization : null;
    }
}
