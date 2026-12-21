<?php

declare(strict_types=1);

use App\Actions\UpdateOrganizationMembershipRole;
use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use App\Support\OrganizationContext;

beforeEach(function (): void {
    $this->organization = Organization::factory()->create();
    $this->owner = User::factory()->forOrganization($this->organization)->create();
});

/**
 * A member whose only role holds exactly these permissions.
 *
 * @param  list<string>  $permissions
 */
function editorHolding(Organization $organization, array $permissions): User
{
    $user = User::factory()->forOrganization($organization, 'Member')->create();

    $role = Role::query()->create([
        'organization_id' => $organization->id,
        'name' => 'Editor '.fake()->unique()->word(),
        'guard_name' => config()->string('auth.defaults.guard'),
        'protected' => false,
    ]);
    $role->syncPermissions($permissions);

    resolve(OrganizationContext::class)->runAs($organization, fn () => $user->syncRoles([$role]));

    return $user->fresh();
}

it('refuses to create a role holding a permission the editor lacks', function (): void {
    $editor = editorHolding($this->organization, ['roles.view', 'roles.manage', 'audit.view']);

    $this->actingAs($editor)
        ->post(route('organization-role.store'), ['name' => 'Climber', 'permissions' => ['audit.view', 'organization.delete']])
        ->assertSessionHasErrors('permissions');

    expect(Role::query()->where('name', 'Climber')->exists())->toBeFalse();
});

it('allows a role of permissions the editor holds', function (): void {
    $editor = editorHolding($this->organization, ['roles.view', 'roles.manage', 'audit.view']);

    $this->actingAs($editor)
        ->post(route('organization-role.store'), ['name' => 'Auditor', 'permissions' => ['audit.view']])
        ->assertSessionHasNoErrors();

    expect(Role::query()->where('name', 'Auditor')->exists())->toBeTrue();
});

it('refuses a permission outside the editors role even next to one they hold', function (): void {
    $editor = editorHolding($this->organization, ['roles.view', 'roles.manage']);

    $this->actingAs($editor)
        ->post(route('organization-role.store'), ['name' => 'Peer', 'permissions' => ['roles.manage', 'ai.proposals.view_any']])
        ->assertSessionHasErrors('permissions');
});

it('refuses to self-edit the editors own role to add a permission they lack', function (): void {
    $editor = editorHolding($this->organization, ['roles.view', 'roles.manage']);
    $own = Role::query()->where('organization_id', $this->organization->id)->where('name', 'like', 'Editor %')->sole();

    $this->actingAs($editor)
        ->patch(route('organization-role.update', $own->id), ['name' => $own->name, 'permissions' => ['roles.view', 'roles.manage', 'organization.delete']])
        ->assertSessionHasErrors('permissions');

    expect($own->fresh()->permissions->pluck('name')->sort()->values()->all())->toBe(['roles.manage', 'roles.view']);
});

it('lets an editor leave a permission they lack in place while changing the rest', function (): void {
    $editor = editorHolding($this->organization, ['roles.view', 'roles.manage', 'audit.view']);

    $target = Role::query()->create([
        'organization_id' => $this->organization->id,
        'name' => 'Mixed',
        'guard_name' => config()->string('auth.defaults.guard'),
        'protected' => false,
    ]);
    $target->syncPermissions(['organization.delete', 'members.view']);

    $this->actingAs($editor)
        ->patch(route('organization-role.update', $target->id), ['name' => 'Mixed', 'permissions' => ['organization.delete', 'audit.view']])
        ->assertSessionHasNoErrors();

    expect($target->fresh()->permissions->pluck('name')->sort()->values()->all())->toBe(['audit.view', 'organization.delete']);
});

it('refuses ai.proposals.view_any to an editor who lacks it', function (): void {
    $editor = editorHolding($this->organization, ['roles.view', 'roles.manage']);

    $this->actingAs($editor)
        ->post(route('organization-role.store'), ['name' => 'Snoop', 'permissions' => ['ai.proposals.view_any']])
        ->assertSessionHasErrors('permissions');
});

it('does not let an editor touch a role of another organization even holding every permission', function (): void {
    $other = Organization::factory()->create();
    User::factory()->forOrganization($other)->create();
    $foreign = Role::query()->where('organization_id', $other->id)->where('name', 'Admin')->sole();

    $this->actingAs($this->owner)
        ->patch(route('organization-role.update', $foreign->id), ['name' => 'Pwned', 'permissions' => []])
        ->assertNotFound();

    expect($foreign->fresh()->name)->toBe('Admin');
});

it('treats a deletion that races an assignment as in use once the assignment lands', function (): void {
    $role = Role::query()->create([
        'organization_id' => $this->organization->id,
        'name' => 'Racy',
        'guard_name' => config()->string('auth.defaults.guard'),
        'protected' => false,
    ]);
    $member = User::factory()->forOrganization($this->organization, 'Member')->create();

    // The assignment goes through the same action the member screen uses.
    resolve(UpdateOrganizationMembershipRole::class)->handle(
        $member->memberships()->sole(),
        'Racy',
    );

    $this->actingAs($this->owner)
        ->delete(route('organization-role.destroy', $role->id))
        ->assertSessionHasErrors('role');

    expect(Role::query()->whereKey($role->id)->exists())->toBeTrue();
});
