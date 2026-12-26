<?php

declare(strict_types=1);

namespace App\Actions;

use App\Enums\MembershipStatus;
use App\Exceptions\LastActiveOwnerException;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\Role;
use App\Support\OrganizationContext;
use Illuminate\Database\Eloquent\Builder;

final readonly class AssertNotLastActiveOwner
{
    public function __construct(private OrganizationContext $context) {}

    /**
     * Refuse a change that would leave the organization with nobody holding the
     * protected owner role. Removal, suspension and demotion all route here.
     * An owner whose account is disabled does not count: the owner who stays
     * must be able to sign in. An archived organization is skipped: nobody can
     * act in it, so there is no one to leave without an owner.
     *
     * The organization row is locked first, so call this inside the same
     * transaction as the change it guards: a second owner leaving at the same
     * time waits for the first to commit and then counts one owner, not two.
     *
     * Known limit: owner is an identity (the protected role row), not a
     * grantable permission, so this guard stays a role check by design.
     */
    public function handle(OrganizationMembership $membership): void
    {
        $organization = Organization::query()->whereKey($membership->organization_id)->lockForUpdate()->first();

        if (! $organization instanceof Organization || ! $this->isOwner($membership) || ! $membership->isActive()) {
            return;
        }

        if ($this->otherActiveOwnerCount($membership) > 0) {
            return;
        }

        throw LastActiveOwnerException::withMessages([
            'membership' => __('An organization must keep at least one active owner.'),
        ]);
    }

    private function isOwner(OrganizationMembership $membership): bool
    {
        return $this->context->runAs(
            $membership->organization,
            fn (): bool => $membership->user->hasRole($this->ownerRole($membership)),
        );
    }

    private function otherActiveOwnerCount(OrganizationMembership $membership): int
    {
        $owners = $this->context->runAs(
            $membership->organization,
            fn (): array => $this->ownerRole($membership)->users()->pluck('users.id')->all(),
        );

        return OrganizationMembership::query()
            ->where('organization_id', $membership->organization_id)
            ->where('status', MembershipStatus::Active)
            ->whereIn('user_id', $owners)
            ->where('user_id', '!=', $membership->user_id)
            ->whereHas('user', fn (Builder $query) => $query->where('is_active', true))
            ->count();
    }

    private function ownerRole(OrganizationMembership $membership): Role
    {
        return Role::query()
            ->where('organization_id', $membership->organization_id)
            ->where('protected', true)
            ->firstOrFail();
    }
}
