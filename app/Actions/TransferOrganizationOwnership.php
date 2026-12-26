<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\Role;
use App\Support\OrganizationContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final readonly class TransferOrganizationOwnership
{
    public function __construct(
        private UpdateOrganizationMembershipRole $roles,
        private OrganizationContext $context,
    ) {}

    /**
     * Hand the owner role to an active member and demote the current owner to
     * the configured role in one transaction, holding the organization row lock
     * so two concurrent transfers cannot both pass the owner check. The target
     * is promoted first so the last-owner guard sees two owners when the actor
     * is demoted. Both role changes write their own audit entry.
     *
     * Known limit: the owner check compares against the protected owner role
     * row, not a grantable permission, because ownership is an identity. A
     * second ownership tier would need its own protected flag.
     *
     * @throws ValidationException
     */
    public function handle(OrganizationMembership $actor, OrganizationMembership $target): void
    {
        DB::transaction(function () use ($actor, $target): void {
            Organization::query()->whereKey($actor->organization_id)->lockForUpdate()->first();

            $owner = Role::query()
                ->where('organization_id', $actor->organization_id)
                ->where('protected', true)
                ->firstOrFail();

            $actor->user->unsetRelation('roles');

            $isOwner = $this->context->runAs($actor->organization, fn (): bool => $actor->user->hasRole($owner));

            if (! $isOwner) {
                throw ValidationException::withMessages([
                    'membership' => __('Only an owner can transfer ownership.'),
                ]);
            }

            if ($target->user->is_active === false) {
                throw ValidationException::withMessages([
                    'membership' => __('Ownership cannot go to a disabled account.'),
                ]);
            }

            if ($target->is($actor) || ! $target->isActive()) {
                throw ValidationException::withMessages([
                    'membership' => __('Ownership can only go to another active member.'),
                ]);
            }

            $demotion = config()->string('organizations.transfer_demotion_role');

            $demotionExists = Role::query()
                ->where('organization_id', $actor->organization_id)
                ->where('name', $demotion)
                ->exists();

            if (! $demotionExists) {
                throw ValidationException::withMessages([
                    'membership' => __('This organization has no ":role" role for the former owner to take.', ['role' => $demotion]),
                ]);
            }

            $this->roles->handle($target, $owner->name);
            $this->roles->handle($actor, $demotion);
        });
    }
}
