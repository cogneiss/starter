<?php

declare(strict_types=1);

namespace App\Actions;

use App\Enums\MembershipStatus;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * The people a billing notice goes to: the owners who are active here and not
 * deactivated; with none, the earliest such member, as
 * Organization::stripeEmail() falls back.
 */
final readonly class ResolveBillingRecipients
{
    /**
     * @return Collection<int, User>
     */
    public function handle(Organization $organization): Collection
    {
        $active = fn (): BelongsToMany => $organization->users()
            ->wherePivot('status', MembershipStatus::Active->value)
            ->where('users.is_active', true);

        $owners = $active()->whereIn('users.id', $organization->owners()->select('users.id'))->get();

        return $owners->isNotEmpty() ? $owners : $active()->oldest('organization_memberships.created_at')->limit(1)->get();
    }
}
