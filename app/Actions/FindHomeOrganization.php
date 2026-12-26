<?php

declare(strict_types=1);

namespace App\Actions;

use App\Enums\MembershipStatus;
use App\Models\Organization;
use App\Models\User;
use App\Support\OrganizationUrl;

final readonly class FindHomeOrganization
{
    public function __construct(private OrganizationUrl $urls) {}

    /**
     * The organization a user with nothing bound is sent to: the current one
     * when it qualifies, otherwise the first by name, then id. It qualifies when
     * it is not archived, the membership is active and its slug can be served.
     */
    public function handle(User $user): ?Organization
    {
        $qualifying = $user->organizations()
            ->wherePivot('status', MembershipStatus::Active->value)
            ->orderBy('organizations.name')
            ->orderBy('organizations.id')
            ->get()
            ->filter(fn (Organization $organization): bool => $this->urls->to($organization, '/') !== null);

        return $qualifying->firstWhere('id', $user->current_organization_id) ?? $qualifying->first();
    }
}
