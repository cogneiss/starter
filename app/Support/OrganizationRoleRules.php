<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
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
            ->when($except instanceof Role, fn ($query) => $query->whereKeyNot($except?->getKey()))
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
        $missing = array_values(array_filter(
            $granted,
            fn (string $permission): bool => ! $this->context->runAs($organization, fn (): bool => $editor->can($permission)),
        ));

        if ($missing !== []) {
            throw ValidationException::withMessages([
                'permissions' => __('ui.organization_roles.cannot_grant', ['permissions' => implode(', ', $missing)]),
            ]);
        }
    }
}
