<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Activity;
use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use App\Support\OrganizationRoleRules;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

final readonly class CreateOrganizationRole
{
    public function __construct(
        private SyncPermissions $permissions,
        private OrganizationRoleRules $rules,
    ) {}

    /**
     * Create a custom role. The editor can grant only permissions they hold
     * themselves, so a role builder is never a way to climb.
     *
     * @param  list<string>  $permissions
     *
     * @throws ValidationException
     */
    public function handle(Organization $organization, User $editor, string $name, array $permissions): Role
    {
        $name = mb_trim($name);

        $this->rules->assertNameAvailable($organization, $name);
        $this->rules->assertGrantable($organization, $editor, $permissions);

        $this->permissions->handle();

        $guard = config()->string('auth.defaults.guard');

        return DB::transaction(function () use ($organization, $editor, $name, $permissions, $guard): Role {
            $role = Role::query()->create([
                'organization_id' => $organization->id,
                'name' => $name,
                'guard_name' => $guard,
                'protected' => false,
            ]);

            $role->syncPermissions(Permission::query()->where('guard_name', $guard)->whereIn('name', $permissions)->get());

            resolve(PermissionRegistrar::class)->forgetCachedPermissions();

            // Role rows are not audited by the wildcard listener, and an
            // activity subject must be a uuid, so the organization is the subject.
            Activity::query()->create([
                'organization_id' => $organization->id,
                'log_name' => 'audit',
                'description' => 'role_created Role',
                'subject_type' => $organization->getMorphClass(),
                'subject_id' => $organization->getKey(),
                'event' => 'role_created',
                'causer_type' => $editor->getMorphClass(),
                'causer_id' => $editor->getKey(),
                'properties' => ['after' => ['role_id' => $role->id, 'name' => $name, 'permissions' => $permissions]],
            ]);

            return $role;
        });
    }
}
