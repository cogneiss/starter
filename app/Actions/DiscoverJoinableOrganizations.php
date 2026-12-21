<?php

declare(strict_types=1);

namespace App\Actions;

use App\Domains\NormalizeDomain;
use App\Enums\DomainPurpose;
use App\Models\OrganizationDomain;
use App\Models\OrganizationMembership;
use App\Models\User;
use App\Support\RowSecurity;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

final readonly class DiscoverJoinableOrganizations
{
    public function __construct(private NormalizeDomain $normalize) {}

    /**
     * The verified email domains that let this person join an organization.
     * Only a verified address counts, and only an exact match: a subdomain of
     * the claimed name is a different name. Anyone who already has a membership
     * row, suspended included, is left out, so a domain join can never
     * reactivate a suspension. The lookup crosses organizations on purpose, so
     * it runs past the scope and the row-level policy.
     *
     * @return Collection<int, OrganizationDomain>
     */
    public function handle(User $user): Collection
    {
        $domain = $this->emailDomain($user);

        if ($domain === null) {
            return new Collection;
        }

        // Cross-organization on purpose: the person has no organization bound yet.
        return RowSecurity::bypass(fn (): Collection => OrganizationDomain::withoutOrganizationScope()
            ->where('domain', $domain)
            ->where('purpose', DomainPurpose::Email)
            ->whereNotNull('verified_at')
            ->whereNotNull('join_mode')
            ->whereHas('organization')
            ->whereNotIn('organization_id', OrganizationMembership::query()->where('user_id', $user->id)->select('organization_id'))
            ->with('organization')
            ->get());
    }

    /**
     * Whether handle() would return anything, for the flag every page carries.
     * Cached for a minute per person and address, so a page view costs no
     * cross-organization query. Joining forgets it; a domain's own settings
     * changing is seen within the minute.
     */
    public function offersAny(User $user): bool
    {
        return Cache::remember($this->flagKey($user), now()->addMinute(), fn (): bool => $this->handle($user)->isNotEmpty());
    }

    public function forgetOffer(User $user): void
    {
        Cache::forget($this->flagKey($user));
    }

    private function flagKey(User $user): string
    {
        return sprintf('joinable-organizations:%s:%s', $user->id, hash('xxh3', $user->email.'|'.($user->email_verified_at === null ? '0' : '1')));
    }

    private function emailDomain(User $user): ?string
    {
        if ($user->email_verified_at === null) {
            return null;
        }

        return $this->normalize->handle(Str::afterLast($user->email, '@'));
    }
}
