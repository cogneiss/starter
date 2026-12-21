<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Activity;
use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\Role;
use App\Models\User;
use App\Support\OrganizationContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\PermissionRegistrar;

final readonly class DeleteOrganizationRole
{
    public function __construct(private OrganizationContext $context) {}

    /**
     * Delete a custom role nobody holds and no pending invitation names. The
     * role row is locked first, and role assignment takes a shared lock on the
     * same row, so a delete and an assignment cannot both pass their checks.
     *
     * Known limit: an invitation created for the role at the very moment of the
     * delete is not locked against it; the invitation then names a missing role
     * and acceptance is refused with a validation error by AddOrganizationMember,
     * nothing written. Locking the role in CreateOrganizationInvitation is the
     * upgrade path.
     *
     * @throws ValidationException
     */
    public function handle(Organization $organization, Role $role, User $editor): void
    {
        DB::transaction(function () use ($role, $editor, $organization): void {
            $locked = Role::query()->whereKey($role->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->name === config()->string('organizations.transfer_demotion_role')) {
                throw ValidationException::withMessages(['role' => __('ui.organization_roles.demotion_role')]);
            }

            $held = DB::table('model_has_roles')
                ->where('role_id', $locked->id)
                ->exists();

            $invited = $this->context->runAs($organization, fn (): bool => OrganizationInvitation::query()
                ->where('role', $locked->name)
                ->whereNull('accepted_at')
                ->exists());

            if ($held || $invited) {
                throw ValidationException::withMessages(['role' => __('ui.organization_roles.in_use')]);
            }

            $permissions = $locked->permissions()->pluck('name')->sort()->values()->all();

            $locked->delete();

            resolve(PermissionRegistrar::class)->forgetCachedPermissions();

            Activity::query()->create([
                'organization_id' => $organization->id,
                'log_name' => 'audit',
                'description' => 'role_deleted Role',
                'subject_type' => $organization->getMorphClass(),
                'subject_id' => $organization->getKey(),
                'event' => 'role_deleted',
                'causer_type' => $editor->getMorphClass(),
                'causer_id' => $editor->getKey(),
                'properties' => ['before' => ['role_id' => $locked->id, 'name' => $locked->name, 'permissions' => $permissions]],
            ]);
        });
    }
}
