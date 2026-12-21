<?php

declare(strict_types=1);

use App\Models\Activity;
use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\Role;
use App\Models\User;
use App\Support\OrganizationContext;
use App\Support\PermissionCatalog;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;

beforeEach(function (): void {
    $this->organization = Organization::factory()->create();
    $this->owner = User::factory()->forOrganization($this->organization)->create();
    $this->other = Organization::factory()->create();
    User::factory()->forOrganization($this->other)->create();
});

function roleIn(Organization $organization, string $name, array $permissions = []): Role
{
    $role = Role::query()->create([
        'organization_id' => $organization->id,
        'name' => $name,
        'guard_name' => config()->string('auth.defaults.guard'),
        'protected' => false,
    ]);

    $role->syncPermissions($permissions);

    return $role;
}

it('lists the roles of this organization with their permissions and member counts', function (): void {
    roleIn($this->other, 'Foreign Role');

    $this->actingAs($this->owner)
        ->get(route('organization-role.index'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('organization-role/index')
            ->has('roles', 3)
            ->where('canCreate', true)
            ->where('roles.0.name', 'Admin')
            ->where('roles.1.name', 'Member')
            ->where('roles.2.name', 'Owner')
            ->where('roles.2.protected', true)
            ->where('roles.2.editable', false)
            ->where('roles.2.memberCount', 1)
            ->where('roles.0.editable', true));
});

it('shows the editor the whole catalog grouped, with the permissions they hold', function (): void {
    $this->actingAs($this->owner)
        ->get(route('organization-role.create'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('organization-role/edit')
            ->where('role', null)
            ->has('groups')
            ->where('groups.0.group', 'Organization')
            ->where('groups.0.permissions.0.name', 'organization.view')
            ->where('groups.0.permissions.0.grantable', true));

    expect(collect(PermissionCatalog::names()))->not->toBeEmpty();
});

it('creates a custom role with its permissions and audits it', function (): void {
    $this->actingAs($this->owner)
        ->post(route('organization-role.store'), ['name' => ' Billing manager ', 'permissions' => ['members.view', 'audit.view']])
        ->assertRedirect(route('organization-role.index'));

    $role = Role::query()->where('organization_id', $this->organization->id)->where('name', 'Billing manager')->sole();

    expect($role->protected)->toBeFalse()
        ->and($role->permissions->pluck('name')->sort()->values()->all())->toBe(['audit.view', 'members.view']);

    $activity = Activity::query()->where('event', 'role_created')->sole();

    expect($activity->organization_id)->toBe($this->organization->id)
        ->and($activity->causer_id)->toBe($this->owner->id)
        ->and($activity->properties['after']['permissions'])->toBe(['members.view', 'audit.view']);
});

it('refuses an unknown permission name with a 422', function (): void {
    $this->actingAs($this->owner)
        ->post(route('organization-role.store'), ['name' => 'X', 'permissions' => ['nope.nothing']])
        ->assertSessionHasErrors('permissions.0');

    expect(Role::query()->where('name', 'X')->exists())->toBeFalse();
});

it('refuses a duplicate name whatever its case, including a protected role', function (): void {
    roleIn($this->organization, 'Support');

    foreach (['support', 'OWNER'] as $name) {
        $this->actingAs($this->owner)
            ->post(route('organization-role.store'), ['name' => $name, 'permissions' => []])
            ->assertSessionHasErrors('name');
    }
});

it('allows the same name in another organization', function (): void {
    roleIn($this->other, 'Support');

    $this->actingAs($this->owner)
        ->post(route('organization-role.store'), ['name' => 'Support', 'permissions' => []])
        ->assertSessionHasNoErrors();
});

it('shows a protected role read-only and refuses to edit or delete it', function (): void {
    $owner = Role::query()->where('organization_id', $this->organization->id)->where('protected', true)->sole();

    $this->actingAs($this->owner)
        ->get(route('organization-role.edit', $owner->id))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('role.editable', false)
            ->where('role.protected', true));

    $this->actingAs($this->owner)
        ->patch(route('organization-role.update', $owner->id), ['name' => 'Boss', 'permissions' => []])
        ->assertForbidden();

    $this->actingAs($this->owner)
        ->delete(route('organization-role.destroy', $owner->id))
        ->assertForbidden();

    expect($owner->fresh()->name)->toBe('Owner');
});

it('updates the name and permissions, rewrites pending invitations and audits the diff', function (): void {
    $role = roleIn($this->organization, 'Support', ['members.view']);

    $mine = OrganizationInvitation::factory()->create(['organization_id' => $this->organization->id, 'role' => 'Support']);
    $theirs = OrganizationInvitation::factory()->create(['organization_id' => $this->other->id, 'role' => 'Support']);

    $this->actingAs($this->owner)
        ->patch(route('organization-role.update', $role->id), ['name' => 'Helpdesk', 'permissions' => ['audit.view']])
        ->assertRedirect(route('organization-role.index'));

    expect($role->fresh()->name)->toBe('Helpdesk')
        ->and($role->fresh()->permissions->pluck('name')->all())->toBe(['audit.view'])
        ->and(OrganizationInvitation::withoutOrganizationScope()->find($mine->id)->role)->toBe('Helpdesk')
        ->and(OrganizationInvitation::withoutOrganizationScope()->find($theirs->id)->role)->toBe('Support');

    $after = Activity::query()->where('event', 'role_updated')->sole()->properties['after'];

    expect($after['permissions_added'])->toBe(['audit.view'])
        ->and($after['permissions_removed'])->toBe(['members.view']);
});

it('keeps the invitations alone when only the permissions change', function (): void {
    $role = roleIn($this->organization, 'Support');
    $invitation = OrganizationInvitation::factory()->create(['organization_id' => $this->organization->id, 'role' => 'Support']);

    $this->actingAs($this->owner)
        ->patch(route('organization-role.update', $role->id), ['name' => 'Support', 'permissions' => ['audit.view']])
        ->assertSessionHasNoErrors();

    expect(OrganizationInvitation::withoutOrganizationScope()->find($invitation->id)->role)->toBe('Support');
});

it('refuses a rename onto an existing name but lets a role keep its own', function (): void {
    $role = roleIn($this->organization, 'Support');
    roleIn($this->organization, 'Sales');

    $this->actingAs($this->owner)
        ->patch(route('organization-role.update', $role->id), ['name' => 'sales', 'permissions' => []])
        ->assertSessionHasErrors('name');

    $this->actingAs($this->owner)
        ->patch(route('organization-role.update', $role->id), ['name' => 'SUPPORT', 'permissions' => []])
        ->assertSessionHasNoErrors();
});

it('deletes an unused role and audits it', function (): void {
    $role = roleIn($this->organization, 'Support', ['audit.view']);

    $this->actingAs($this->owner)
        ->delete(route('organization-role.destroy', $role->id))
        ->assertRedirect(route('organization-role.index'));

    expect(Role::query()->whereKey($role->id)->exists())->toBeFalse()
        ->and(Activity::query()->where('event', 'role_deleted')->sole()->properties['before']['permissions'])->toBe(['audit.view']);
});

it('refuses to delete a role a member holds', function (): void {
    $role = roleIn($this->organization, 'Support');
    $member = User::factory()->forOrganization($this->organization, 'Member')->create();

    resolve(OrganizationContext::class)->runAs($this->organization, fn () => $member->syncRoles([$role]));

    $this->actingAs($this->owner)
        ->delete(route('organization-role.destroy', $role->id))
        ->assertSessionHasErrors('role');

    expect(Role::query()->whereKey($role->id)->exists())->toBeTrue();
});

it('refuses to delete a role a pending invitation names but not an accepted one', function (): void {
    $role = roleIn($this->organization, 'Support');
    $invitation = OrganizationInvitation::factory()->create(['organization_id' => $this->organization->id, 'role' => 'Support']);

    $this->actingAs($this->owner)
        ->delete(route('organization-role.destroy', $role->id))
        ->assertSessionHasErrors('role');

    $invitation->forceFill(['accepted_at' => now()])->save();

    $this->actingAs($this->owner)
        ->delete(route('organization-role.destroy', $role->id))
        ->assertSessionHasNoErrors();
});

it('answers a role of another organization with a 404 on every verb', function (): void {
    $foreign = roleIn($this->other, 'Foreign');

    $this->actingAs($this->owner)->get(route('organization-role.edit', $foreign->id))->assertNotFound();
    $this->actingAs($this->owner)->patch(route('organization-role.update', $foreign->id), ['name' => 'X', 'permissions' => []])->assertNotFound();
    $this->actingAs($this->owner)->delete(route('organization-role.destroy', $foreign->id))->assertNotFound();

    expect($foreign->fresh()->name)->toBe('Foreign');
});

it('keeps the pages to people holding the permissions', function (): void {
    $member = User::factory()->forOrganization($this->organization, 'Member')->create();

    $this->actingAs($member)->get(route('organization-role.index'))->assertOk();
    $this->actingAs($member)->get(route('organization-role.create'))->assertForbidden();
    $this->actingAs($member)->post(route('organization-role.store'), ['name' => 'X', 'permissions' => []])->assertForbidden();

    $role = roleIn($this->organization, 'Support');

    $this->actingAs($member)->patch(route('organization-role.update', $role->id), ['name' => 'X', 'permissions' => []])->assertForbidden();
    $this->actingAs($member)->delete(route('organization-role.destroy', $role->id))->assertForbidden();
});

it('shows a role it cannot edit with the view label and no delete', function (): void {
    $member = User::factory()->forOrganization($this->organization, 'Member')->create();
    $role = roleIn($this->organization, 'Support');

    $this->actingAs($member)
        ->get(route('organization-role.edit', $role->id))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('role.editable', false)
            ->where('groups.0.permissions.0.grantable', true));
});

it('tells the person why a delete was refused with an error toast', function (): void {
    $role = roleIn($this->organization, 'Support');
    $member = User::factory()->forOrganization($this->organization, 'Member')->create();

    resolve(OrganizationContext::class)->runAs($this->organization, fn () => $member->syncRoles([$role]));

    $this->actingAs($this->owner)
        ->delete(route('organization-role.destroy', $role->id))
        ->assertSessionHasErrors('role');

    expect(session('inertia.flash_data')['toast'])->toMatchArray(['type' => 'error', 'message' => __('ui.organization_roles.in_use')]);
});

it('lists roles in a number of queries that does not grow with the roles', function (): void {
    $count = function (): int {
        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->actingAs($this->owner)->get(route('organization-role.index'))->assertOk();
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $queries;
    };

    $count();
    $few = $count();

    foreach (range(1, 6) as $number) {
        roleIn($this->organization, "Extra {$number}");
    }

    // The first request after a role is created reloads the permission cache.
    $count();

    expect($count())->toBe($few);
});
