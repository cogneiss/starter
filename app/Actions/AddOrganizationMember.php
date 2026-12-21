<?php

declare(strict_types=1);

namespace App\Actions;

use App\Contracts\SeatGuard;
use App\Enums\MembershipStatus;
use App\Jobs\RecountOrganizationSeats;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\Role;
use App\Models\User;
use App\Support\OrganizationContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * The one place a person becomes a member. It never creates an account: a new
 * account is made by CreateUser, behind AssertRegistrationAllowed, so a signup
 * mode that refuses a stranger refuses them before any membership is tried.
 */
final readonly class AddOrganizationMember
{
    public function __construct(
        private OrganizationContext $context,
        private SeatGuard $seats,
        private DiscoverJoinableOrganizations $joinable,
    ) {}

    /**
     * Adding somebody who already has a membership row returns it untouched and
     * leaves seats alone; the role is still assigned, as accepting twice always did.
     *
     * @throws InvalidArgumentException when the user is not a persisted account
     * @throws ValidationException when the organization has no role of that name, before anything is written
     */
    public function handle(Organization $organization, User $user, string $roleName): OrganizationMembership
    {
        throw_unless($user->exists, InvalidArgumentException::class, 'A member must be an existing account; create it through CreateUser.');

        $role = $this->context->runAs($organization, fn (): ?Role => Role::query()
            ->where('organization_id', $organization->id)
            ->where('name', $roleName)
            ->first());

        if (! $role instanceof Role) {
            throw ValidationException::withMessages([
                'role' => __('That role does not exist in this organization.'),
            ]);
        }

        // One transaction, so the organization lock the seat guard takes is held until the row exists.
        [$existing, $membership] = DB::transaction(function () use ($organization, $user): array {
            $existing = OrganizationMembership::query()
                ->where('organization_id', $organization->id)
                ->where('user_id', $user->id)
                ->first();

            if (! $existing instanceof OrganizationMembership) {
                $this->seats->assertCanAdd($organization);
            }

            return [$existing, $existing ?? OrganizationMembership::query()->create([
                'organization_id' => $organization->id,
                'user_id' => $user->id,
                'status' => MembershipStatus::Active,
                'joined_at' => now(),
            ])];
        });

        $this->context->runAs($organization, fn (): User => $user->assignRole($role));

        if ($user->current_organization_id === null) {
            $user->forceFill(['current_organization_id' => $organization->id])->save();
        }

        if (! $existing instanceof OrganizationMembership) {
            $this->joinable->forgetOffer($user);
            dispatch(new RecountOrganizationSeats($organization->id));
        }

        return $membership;
    }
}
