<?php

declare(strict_types=1);

namespace App\Actions;

use App\Domains\NormalizeDomain;
use App\Enums\DomainPurpose;
use App\Models\Organization;
use App\Models\OrganizationDomain;
use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final readonly class AddOrganizationDomain
{
    public function __construct(private NormalizeDomain $normalize) {}

    /**
     * Records an unverified claim. Nothing is granted until the TXT record is
     * seen, and an unverified claim never blocks another organization. The
     * claim is refused when the name is not a plain hostname, is the
     * application's own host or lives under it, or (for email) is a public
     * mail provider.
     *
     * @throws ValidationException
     */
    public function handle(Organization $organization, User $creator, string $domain, DomainPurpose $purpose): OrganizationDomain
    {
        $name = $this->normalize->handle($domain);

        if ($name === null) {
            throw ValidationException::withMessages(['domain' => __('ui.organization_domains.invalid')]);
        }

        if ($this->isApplicationHost($name)) {
            throw ValidationException::withMessages(['domain' => __('ui.organization_domains.reserved')]);
        }

        if ($purpose === DomainPurpose::Email && in_array($name, config()->array('domains.public_email_providers'), true)) {
            throw ValidationException::withMessages(['domain' => __('ui.organization_domains.public_provider')]);
        }

        if (OrganizationDomain::query()->where('domain', $name)->where('purpose', $purpose)->exists()) {
            throw ValidationException::withMessages(['domain' => __('ui.organization_domains.duplicate')]);
        }

        return OrganizationDomain::query()->create([
            'organization_id' => $organization->id,
            'domain' => $name,
            'purpose' => $purpose,
            'verification_token' => Str::lower(Str::random(40)),
            'created_by_id' => $creator->id,
        ]);
    }

    private function isApplicationHost(string $name): bool
    {
        $apex = parse_url(config()->string('app.url'), PHP_URL_HOST);

        if (! is_string($apex) || $apex === '') {
            return false;
        }

        $apex = Str::lower($apex);

        return $name === $apex || str_ends_with($name, '.'.$apex);
    }
}
