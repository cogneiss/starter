<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\CreateOrganizationRole;
use App\Actions\DeleteOrganizationRole;
use App\Actions\UpdateOrganizationRole;
use App\Data\OrganizationRoleData;
use App\Data\PermissionGroupData;
use App\Enums\KnownFeatures;
use App\Http\Requests\OrganizationRoleRequest;
use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use App\Support\OrganizationContext;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Pennant\Feature;

final readonly class OrganizationRoleController
{
    public function __construct(private OrganizationContext $context) {}

    public function index(#[CurrentUser] User $user): Response
    {
        Gate::authorize('viewAny', Role::class);

        return Inertia::render('organization-role/index', [
            'roles' => Role::query()
                ->where('organization_id', $this->context->id())
                ->with('permissions')
                ->withCount('users')
                ->orderBy('name')
                ->get()
                ->map(fn (Role $role): OrganizationRoleData => OrganizationRoleData::fromModel($role, $user->can('update', $role), $role->users_count))
                ->values()
                ->all(),
            'canCreate' => $user->can('create', Role::class) && Feature::active(KnownFeatures::CustomRoles->value),
            'planGated' => ! Feature::active(KnownFeatures::CustomRoles->value),
        ]);
    }

    public function create(#[CurrentUser] User $user): Response
    {
        Gate::authorize('create', Role::class);
        abort_unless(Feature::active(KnownFeatures::CustomRoles->value), 404);

        return Inertia::render('organization-role/edit', [
            'role' => null,
            'groups' => PermissionGroupData::fromCatalog(fn (string $permission): bool => $user->can($permission)),
        ]);
    }

    public function store(OrganizationRoleRequest $request, #[CurrentUser] User $user, CreateOrganizationRole $action): RedirectResponse
    {
        Gate::authorize('create', Role::class);
        abort_unless(Feature::active(KnownFeatures::CustomRoles->value), 404);

        /** @var list<string> $permissions */
        $permissions = $request->array('permissions');

        $action->handle($this->organization(), $user, $request->string('name')->value(), $permissions);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('ui.organization_roles.created'),
        ]);

        return to_route('organization-role.index');
    }

    public function edit(int $role, #[CurrentUser] User $user): Response
    {
        $record = $this->find($role);

        Gate::authorize('view', $record);

        return Inertia::render('organization-role/edit', [
            'role' => OrganizationRoleData::fromModel($record, $user->can('update', $record), $record->users()->count()),
            'groups' => PermissionGroupData::fromCatalog(fn (string $permission): bool => $user->can($permission)),
        ]);
    }

    public function update(int $role, OrganizationRoleRequest $request, #[CurrentUser] User $user, UpdateOrganizationRole $action): RedirectResponse
    {
        $record = $this->find($role);

        Gate::authorize('update', $record);

        /** @var list<string> $permissions */
        $permissions = $request->array('permissions');

        $action->handle($this->organization(), $record, $user, $request->string('name')->value(), $permissions);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('ui.organization_roles.updated'),
        ]);

        return to_route('organization-role.index');
    }

    public function destroy(int $role, #[CurrentUser] User $user, DeleteOrganizationRole $action): RedirectResponse
    {
        $record = $this->find($role);

        Gate::authorize('delete', $record);

        try {
            $action->handle($this->organization(), $record, $user);
        } catch (ValidationException $validationException) {
            // The list has no field to show the reason beside, so it arrives as
            // a toast, the way a refused member change does.
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => $validationException->getMessage(),
            ]);

            throw $validationException;
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('ui.organization_roles.deleted'),
        ]);

        return to_route('organization-role.index');
    }

    /**
     * Role is a Spatie model without the organization scope, so the lookup
     * itself is what makes a foreign id a 404.
     */
    private function find(int $id): Role
    {
        return Role::query()
            ->where('organization_id', $this->context->id())
            ->with('permissions')
            ->findOrFail($id);
    }

    private function organization(): Organization
    {
        $organization = $this->context->get();
        assert($organization instanceof Organization);

        return $organization;
    }
}
