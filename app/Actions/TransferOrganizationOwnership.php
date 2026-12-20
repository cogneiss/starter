<?php

declare(strict_types=1);

namespace App\Actions;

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
     * admin in one transaction. The target is promoted first so the last-owner
     * guard sees two owners when the actor is demoted. Both role changes write
     * their own audit entry.
     *
     * @throws ValidationException
     */
    public function handle(OrganizationMembership $actor, OrganizationMembership $target): void
    {
        $owner = Role::query()
            ->where('organization_id', $actor->organization_id)
            ->where('protected', true)
            ->firstOrFail();

        $isOwner = $this->context->runAs($actor->organization, fn (): bool => $actor->user->hasRole($owner));

        if (! $isOwner) {
            throw ValidationException::withMessages([
                'membership' => __('Only an owner can transfer ownership.'),
            ]);
        }

        if ($target->is($actor) || ! $target->isActive()) {
            throw ValidationException::withMessages([
                'membership' => __('Ownership can only go to another active member.'),
            ]);
        }

        DB::transaction(function () use ($actor, $target, $owner): void {
            $this->roles->handle($target, $owner->name);
            $this->roles->handle($actor, 'Admin');
        });
    }
}
