<?php

declare(strict_types=1);

use App\Actions\RequestOrganizationAccess;
use App\Actions\UpdateOrganizationMembershipRole;
use App\Enums\AccessRequestStatus;
use App\Enums\DomainJoinMode;
use App\Models\Organization;
use App\Models\OrganizationAccessRequest;
use App\Models\OrganizationDomain;
use App\Models\OrganizationInvitation;
use App\Models\Role;
use App\Models\User;
use App\Notifications\OrganizationAccessRequested;
use App\Support\OrganizationContext;
use Illuminate\Support\Facades\Notification;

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

it('refuses a member who can edit members assigning themselves a stronger custom role', function (): void {
    $editor = editorHolding($this->organization, ['roles.view', 'roles.manage', 'members.view', 'members.update']);
    $deleter = Role::query()->create([
        'organization_id' => $this->organization->id,
        'name' => 'Deleter',
        'guard_name' => config()->string('auth.defaults.guard'),
        'protected' => false,
    ]);
    $deleter->syncPermissions(['organization.delete', 'members.view']);

    $this->actingAs($editor)
        ->patch(route('organization-member.update', $editor->memberships()->sole()->id), ['role' => 'Deleter'])
        ->assertSessionHasErrors('role');

    resolve(OrganizationContext::class)->runAs($this->organization, function () use ($editor): void {
        expect($editor->fresh()->can('organization.delete'))->toBeFalse();
    });
});

it('refuses an admin assigning themselves the owner role', function (): void {
    $admin = User::factory()->forOrganization($this->organization, 'Admin')->create();

    $this->actingAs($admin)
        ->patch(route('organization-member.update', $admin->memberships()->sole()->id), ['role' => 'Owner'])
        ->assertSessionHasErrors('role');

    resolve(OrganizationContext::class)->runAs($this->organization, function () use ($admin): void {
        expect($admin->fresh()->getRoleNames()->all())->toBe(['Admin']);
    });
});

it('still lets an owner assign any role', function (): void {
    $member = User::factory()->forOrganization($this->organization, 'Member')->create();

    $this->actingAs($this->owner)
        ->patch(route('organization-member.update', $member->memberships()->sole()->id), ['role' => 'Admin'])
        ->assertSessionHasNoErrors();
});

it('refuses an invitation to a role stronger than the inviter holds', function (): void {
    $inviter = editorHolding($this->organization, ['members.view', 'members.invite']);

    $this->actingAs($inviter)
        ->post(route('organization-invitation.store'), ['email' => 'alt@example.com', 'role' => 'Owner'])
        ->assertSessionHasErrors('role');

    expect(OrganizationInvitation::query()->where('email', 'alt@example.com')->exists())->toBeFalse();
});

it('refuses an invitation to a custom role carrying a permission the inviter lacks', function (): void {
    $inviter = editorHolding($this->organization, ['members.view', 'members.invite']);
    $strong = Role::query()->create([
        'organization_id' => $this->organization->id,
        'name' => 'Strong',
        'guard_name' => config()->string('auth.defaults.guard'),
        'protected' => false,
    ]);
    $strong->syncPermissions(['members.invite', 'organization.delete']);

    $this->actingAs($inviter)
        ->post(route('organization-invitation.store'), ['email' => 'alt@example.com', 'role' => 'Strong'])
        ->assertSessionHasErrors('role');

    expect(OrganizationInvitation::query()->where('email', 'alt@example.com')->exists())->toBeFalse();
});

it('allows an invitation to a role made of permissions the inviter holds', function (): void {
    $inviter = editorHolding($this->organization, ['members.view', 'members.invite', 'audit.view']);
    $weaker = Role::query()->create([
        'organization_id' => $this->organization->id,
        'name' => 'Weaker',
        'guard_name' => config()->string('auth.defaults.guard'),
        'protected' => false,
    ]);
    $weaker->syncPermissions(['audit.view']);

    $this->actingAs($inviter)
        ->post(route('organization-invitation.store'), ['email' => 'peer@example.com', 'role' => 'Weaker'])
        ->assertSessionHasNoErrors();

    expect(OrganizationInvitation::query()->where('email', 'peer@example.com')->exists())->toBeTrue();
});

it('refuses to rename or delete the role an ownership transfer demotes the former owner into', function (): void {
    $admin = Role::query()->where('organization_id', $this->organization->id)->where('name', config()->string('organizations.transfer_demotion_role'))->sole();

    $this->actingAs($this->owner)
        ->patch(route('organization-role.update', $admin->id), ['name' => 'Manager', 'permissions' => $admin->permissions->pluck('name')->all()])
        ->assertSessionHasErrors('name');

    $this->actingAs($this->owner)
        ->delete(route('organization-role.destroy', $admin->id))
        ->assertSessionHasErrors('role');

    expect($admin->fresh()->name)->toBe('Admin');
});

it('refuses a domain manager setting a join role stronger than their own', function (): void {
    $editor = editorHolding($this->organization, ['domains.manage']);
    $domain = OrganizationDomain::factory()->verified()->create(['organization_id' => $this->organization->id, 'domain' => 'acme.com']);

    $this->actingAs($editor)
        ->patch(route('organization-domain.update', $domain), ['join_mode' => 'auto', 'join_role' => 'Admin'])
        ->assertSessionHasErrors('join_role');

    expect($domain->fresh()->join_mode)->toBeNull()
        ->and($domain->fresh()->join_role)->toBeNull();
});

it('lets a domain manager set a join role made of permissions they hold', function (): void {
    $editor = editorHolding($this->organization, ['domains.manage', 'members.invite', 'audit.view']);
    $weaker = Role::query()->create([
        'organization_id' => $this->organization->id,
        'name' => 'Weaker',
        'guard_name' => config()->string('auth.defaults.guard'),
        'protected' => false,
    ]);
    $weaker->syncPermissions(['audit.view']);

    $domain = OrganizationDomain::factory()->verified()->create(['organization_id' => $this->organization->id, 'domain' => 'acme.com']);

    $this->actingAs($editor)
        ->patch(route('organization-domain.update', $domain), ['join_mode' => 'auto', 'join_role' => 'Weaker'])
        ->assertSessionHasNoErrors();

    expect($domain->fresh()->join_role)->toBe('Weaker');
});

it('checks the default join role when a domain manager sets no role', function (): void {
    config(['organizations.default_join_role' => 'Admin']);
    $editor = editorHolding($this->organization, ['domains.manage']);
    $domain = OrganizationDomain::factory()->verified()->create(['organization_id' => $this->organization->id, 'domain' => 'acme.com']);

    $this->actingAs($editor)
        ->patch(route('organization-domain.update', $domain), ['join_mode' => 'auto'])
        ->assertSessionHasErrors('join_role');

    expect($domain->fresh()->join_mode)->toBeNull();
});

it('refuses an approver admitting someone into a role stronger than their own', function (): void {
    $domain = OrganizationDomain::factory()->verified()->create([
        'organization_id' => $this->organization->id,
        'domain' => 'acme.com',
        'join_mode' => DomainJoinMode::Request,
        'join_role' => 'Admin',
    ]);
    $person = User::factory()->create(['email' => 'ada@acme.com']);
    $approver = editorHolding($this->organization, ['members.view', 'members.invite']);

    resolve(RequestOrganizationAccess::class)->handle($person, $domain);
    $request = OrganizationAccessRequest::withoutOrganizationScope()->sole();

    $this->flushSession();
    auth()->forgetGuards();
    $this->actingAs($approver)
        ->patch(route('organization-access-request.update', $request), ['decision' => 'approve'])
        ->assertSessionHasErrors('request');

    expect($request->fresh()->status)->toBe(AccessRequestStatus::Pending)
        ->and($person->memberships()->exists())->toBeFalse();

    $this->flushSession();
    auth()->forgetGuards();
    $this->actingAs($this->owner)
        ->patch(route('organization-access-request.update', $request), ['decision' => 'approve'])
        ->assertSessionHasNoErrors();

    expect($person->memberships()->exists())->toBeTrue();
});

it('tells only the members who can invite when somebody asks to join', function (): void {
    Notification::fake();
    $domain = OrganizationDomain::factory()->verified()->create([
        'organization_id' => $this->organization->id,
        'domain' => 'acme.com',
        'join_mode' => DomainJoinMode::Request,
    ]);
    $inviter = editorHolding($this->organization, ['members.view', 'members.invite']);
    $viewer = editorHolding($this->organization, ['members.view']);
    $person = User::factory()->create(['email' => 'ada@acme.com']);

    resolve(RequestOrganizationAccess::class)->handle($person, $domain);

    Notification::assertSentTo($this->owner, OrganizationAccessRequested::class);
    Notification::assertSentTo($inviter, OrganizationAccessRequested::class);
    Notification::assertNotSentTo($viewer, OrganizationAccessRequested::class);
});

it('refuses an admin demoting an owner and lets an owner demote an owner', function (): void {
    $secondOwner = User::factory()->forOrganization($this->organization, 'Owner')->create();
    $admin = User::factory()->forOrganization($this->organization, 'Admin')->create();

    $this->actingAs($admin)
        ->patch(route('organization-member.update', $secondOwner->memberships()->sole()->id), ['role' => 'Member'])
        ->assertSessionHasErrors('role');

    resolve(OrganizationContext::class)->runAs($this->organization, function () use ($secondOwner): void {
        expect($secondOwner->fresh()->getRoleNames()->all())->toBe(['Owner']);
    });

    $this->flushSession();
    auth()->forgetGuards();
    $this->actingAs($this->owner)
        ->patch(route('organization-member.update', $secondOwner->memberships()->sole()->id), ['role' => 'Member'])
        ->assertSessionHasNoErrors();

    resolve(OrganizationContext::class)->runAs($this->organization, function () use ($secondOwner): void {
        expect($secondOwner->fresh()->getRoleNames()->all())->toBe(['Member']);
    });
});
