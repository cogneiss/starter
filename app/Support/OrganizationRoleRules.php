<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * The two checks every role edit shares: a name is unique inside the
 * organization whatever its case, and an editor grants only what they hold.
 */
final readonly class OrganizationRoleRules
{
    public function __construct(private OrganizationContext $context) {}

    /**
     * @throws ValidationException
     */
    public function assertNameAvailable(Organization $organization, string $name, ?Role $except = null): void
    {
        $taken = Role::query()
            ->where('organization_id', $organization->id)
            ->whereRaw('lower(name) = ?', [mb_strtolower($name)])
            ->when($except instanceof Role, fn (Builder $query) => $query->whereKeyNot($except?->getKey()))
            ->exists();

        if ($taken) {
            throw ValidationException::withMessages(['name' => __('ui.organization_roles.name_taken')]);
        }
    }

    /**
     * Refuse any permission the editor does not hold in the organization, `roles.manage` included.
     *
     * @param  list<string>  $granted
     *
     * @throws ValidationException
     */
    public function assertGrantable(Organization $organization, User $editor, array $granted): void
    {
        $missing = $this->missingPermissions($organization, $editor, $granted);

        if ($missing !== []) {
            throw ValidationException::withMessages([
                'permissions' => __('ui.organization_roles.cannot_grant', ['permissions' => implode(', ', $missing)]),
            ]);
        }
    }

    /**
     * Whether the actor may put somebody into the named role: the grant ability
     * allows it and the actor holds every permission the role carries. The first
     * alone lets a member who can invite hand out a role stronger than their own.
     */
    public function canAssign(Organization $organization, User $actor, string $roleName): bool
    {
        $role = $this->find($organization, $roleName);

        if (! $role instanceof Role) {
            return false;
        }

        return $this->context->runAs($organization, fn (): bool => Gate::forUser($actor)->allows('grant', $role))
            && $this->missingPermissions($organization, $actor, $this->permissionNames($role)) === [];
    }

    /**
     * The same rule as canAssign, as an error a form can show under `$field`.
     *
     * @throws ValidationException
     */
    public function assertAssignable(Organization $organization, User $actor, string $roleName, string $field = 'role'): void
    {
        $role = $this->find($organization, $roleName);

        if (! $role instanceof Role) {
            throw ValidationException::withMessages([$field => __('That role does not exist in this organization.')]);
        }

        if (! $this->context->runAs($organization, fn (): bool => Gate::forUser($actor)->allows('grant', $role))) {
            throw ValidationException::withMessages([$field => __('ui.organization_roles.cannot_assign')]);
        }

        $missing = $this->missingPermissions($organization, $actor, $this->permissionNames($role));

        if ($missing !== []) {
            throw ValidationException::withMessages([
                $field => __('ui.organization_roles.cannot_assign_missing', ['permissions' => implode(', ', $missing)]),
            ]);
        }
    }

    /**
     * The other half of assertAssignable: an actor changes a member's roles only
     * while holding everything the member's current roles carry, so a weaker
     * member cannot demote a stronger one.
     *
     * @throws ValidationException
     */
    public function assertMayReplaceRolesOf(Organization $organization, User $actor, User $target): void
    {
        /** @var list<string> $current */
        $current = $this->context->runAs($organization, fn (): array => $target->getRoleNames()->values()->all());

        foreach ($current as $roleName) {
            $this->assertAssignable($organization, $actor, $roleName);
        }
    }

    /**
     * @param  list<string>  $permissions
     * @return list<string>
     */
    private function missingPermissions(Organization $organization, User $editor, array $permissions): array
    {
        return array_values(array_filter(
            $permissions,
            fn (string $permission): bool => ! $this->context->runAs($organization, fn (): bool => $editor->can($permission)),
        ));
    }

    /**
     * @return list<string>
     */
    private function permissionNames(Role $role): array
    {
        /** @var list<string> $names */
        $names = $role->permissions()->pluck('name')->all();

        return $names;
    }

    private function find(Organization $organization, string $name): ?Role
    {
        return $this->context->runAs($organization, fn (): ?Role => Role::query()
            ->where('organization_id', $organization->id)
            ->where('name', $name)
            ->first());
    }
}
