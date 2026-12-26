<?php

declare(strict_types=1);

namespace App\Actions;

use App\Enums\MembershipStatus;
use App\Models\Organization;
use App\Models\User;
use App\Support\OrganizationUrl;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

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
        $current = $user->current_organization_id === null
            ? null
            : $this->active($user)->whereKey($user->current_organization_id)->first();

        if ($current instanceof Organization && $this->servable($current)) {
            return $current;
        }

        // A cursor, so the search stops at the first slug that can be served.
        return $this->active($user)
            ->orderBy('organizations.name')
            ->orderBy('organizations.id')
            ->cursor()
            ->first($this->servable(...));
    }

    /**
     * @return BelongsToMany<Organization, User>
     */
    private function active(User $user): BelongsToMany
    {
        return $user->organizations()->wherePivot('status', MembershipStatus::Active->value);
    }

    private function servable(Organization $organization): bool
    {
        return $this->urls->to($organization, '/') !== null;
    }
}
