<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Activity;
use App\Models\Organization;
use App\Models\OrganizationDomain;
use App\Models\OrganizationInvitation;
use App\Models\Role;
use App\Models\User;
use App\Support\OrganizationContext;
use App\Support\OrganizationRoleRules;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

final readonly class UpdateOrganizationRole
{
    public function __construct(
        private SyncPermissions $permissions,
        private OrganizationRoleRules $rules,
        private OrganizationContext $context,
    ) {}

    /**
     * Rename a custom role and replace its permissions. Only the permissions the
     * role does not hold yet count as granted, so an editor can leave a
     * permission they lack in place but cannot add one. A rename rewrites the
     * pending invitations and the domain join roles, which carry the role by
     * name, in the same transaction.
     *
     * The domains that hand the role out by name follow the rename too.
     *
     * @param  list<string>  $permissions
     *
     * @throws ValidationException
     */
    public function handle(Organization $organization, Role $role, User $editor, string $name, array $permissions): Role
    {
        $name = mb_trim($name);
        $this->rules->assertNameAvailable($organization, $name, $role);

        $this->permissions->handle();

        $guard = config()->string('auth.defaults.guard');

        return DB::transaction(function () use ($role, $editor, $organization, $name, $permissions, $guard): Role {
            $locked = Role::query()->whereKey($role->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->name !== $name && $locked->name === config()->string('organizations.transfer_demotion_role')) {
                throw ValidationException::withMessages(['name' => __('ui.organization_roles.demotion_role')]);
            }

            /** @var list<string> $before */
            $before = $locked->permissions()->pluck('name')->sort()->values()->all();
            $added = array_values(array_diff($permissions, $before));
            $removed = array_values(array_diff($before, $permissions));

            $this->rules->assertGrantable($organization, $editor, $added);

            $oldName = $locked->name;

            $locked->forceFill(['name' => $name])->save();
            $locked->syncPermissions(Permission::query()->where('guard_name', $guard)->whereIn('name', $permissions)->get());

            if ($oldName !== $name) {
                $this->context->runAs($organization, fn (): int => OrganizationInvitation::query()
                    ->where('role', $oldName)
                    ->update(['role' => $name]));

                $this->context->runAs($organization, fn (): int => OrganizationDomain::query()
                    ->where('join_role', $oldName)
                    ->update(['join_role' => $name]));
            }

            resolve(PermissionRegistrar::class)->forgetCachedPermissions();

            Activity::query()->create([
                'organization_id' => $organization->id,
                'log_name' => 'audit',
                'description' => 'role_updated Role',
                'subject_type' => $organization->getMorphClass(),
                'subject_id' => $organization->getKey(),
                'event' => 'role_updated',
                'causer_type' => $editor->getMorphClass(),
                'causer_id' => $editor->getKey(),
                'properties' => [
                    'before' => ['role_id' => $locked->id, 'name' => $oldName],
                    'after' => ['role_id' => $locked->id, 'name' => $name, 'permissions_added' => $added, 'permissions_removed' => $removed],
                ],
            ]);

            return $locked;
        });
    }
}
