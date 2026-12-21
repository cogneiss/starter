<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\OrganizationMembership;
use App\Models\Role;
use App\Models\User;
use Generator;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * The access side of an organization export: who belongs and what each role
 * grants. Memberships and roles do not use BelongsToOrganization (memberships
 * are outside row-level security by design), so both queries narrow to the
 * organization by hand. User columns are named one by one, never selected as a
 * whole row, so a credential column added to users later cannot leak in here.
 */
final readonly class OrganizationAccessExport
{
    public function __construct(private OrganizationExportManifest $manifest) {}

    /**
     * One row per membership, with the member's name and email and the names of
     * the roles they hold in this organization.
     *
     * @return iterable<int, array<array-key, mixed>>
     */
    public function memberships(string $organizationId): iterable
    {
        $membership = new OrganizationMembership;

        // Known limit: the membership table has no tenant scope (it is outside
        // row-level security by design), so the organization is named by hand.

        $query = DB::table($membership->getTable().' as m')
            ->leftJoin('users as u', 'u.id', '=', 'm.user_id')
            ->where('m.organization_id', $organizationId)
            ->oldest('m.created_at')
            ->orderBy('m.id')
            ->select(['m.*', 'u.name as user_name', 'u.email as user_email']);

        return $this->streamMemberships($membership, $organizationId, $query->cursor());
    }

    /**
     * One row per role of the organization, with its permission names.
     *
     * @return iterable<int, array<array-key, mixed>>
     */
    public function roles(string $organizationId): iterable
    {
        $role = new Role;

        // Roles are team-scoped by Spatie, not by BelongsToOrganization, so the
        // organization is named by hand.

        $rows = DB::table($role->getTable())->where('organization_id', $organizationId)->orderBy('id')->cursor();

        return $this->streamRoles($role, $rows);
    }

    /**
     * @param  iterable<int, stdClass>  $rows
     * @return Generator<int, array<array-key, mixed>>
     */
    private function streamMemberships(OrganizationMembership $membership, string $organizationId, iterable $rows): Generator
    {
        foreach ($rows as $row) {
            $columns = get_object_vars($row);
            $extra = ['user_name' => $columns['user_name'], 'user_email' => $columns['user_email']];
            unset($columns['user_name'], $columns['user_email']);

            yield [
                ...$this->manifest->visible($membership, $columns),
                ...$extra,
                'roles' => $this->roleNames($organizationId, $row->user_id),
            ];
        }
    }

    /**
     * @param  iterable<int, stdClass>  $rows
     * @return Generator<int, array<array-key, mixed>>
     */
    private function streamRoles(Role $role, iterable $rows): Generator
    {
        foreach ($rows as $row) {
            yield [
                ...$this->manifest->visible($role, get_object_vars($row)),
                'permissions' => $this->permissionNames($row->id),
            ];
        }
    }

    /**
     * @return list<mixed>
     */
    private function permissionNames(mixed $roleId): array
    {
        return array_values(DB::table('role_has_permissions as rp')
            ->join('permissions as p', 'p.id', '=', 'rp.permission_id')
            ->where('rp.role_id', $roleId)
            ->orderBy('p.name')
            ->pluck('p.name')
            ->all());
    }

    /**
     * @return list<string>
     */
    private function roleNames(string $organizationId, mixed $userId): array
    {
        $names = [];

        $rows = DB::table('model_has_roles as mr')
            ->join('roles as r', 'r.id', '=', 'mr.role_id')
            ->where('mr.organization_id', $organizationId)
            ->where('r.organization_id', $organizationId)
            ->where('mr.model_type', (new User)->getMorphClass())
            ->where('mr.model_id', $userId)
            ->orderBy('r.name')
            ->pluck('r.name');

        foreach ($rows as $name) {
            if (is_string($name)) {
                $names[] = $name;
            }
        }

        return $names;
    }
}
