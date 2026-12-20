<?php

declare(strict_types=1);

use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\User;
use Inertia\Support\SessionKey;

/**
 * @return array<string, int>
 */
function passwordConfirmedSession(): array
{
    return ['auth.password_confirmed_at' => time()];
}

function archivedOrganization(Organization $organization, int $daysAgo = 1): Organization
{
    $organization->forceFill(['deleted_at' => now()->subDays($daysAgo)])->save();

    return $organization;
}

it('archives the organization and moves members to another active membership', function (): void {
    $organization = Organization::factory()->create();
    $other = Organization::factory()->create(['name' => 'Zeta']);
    $owner = User::factory()->forOrganization($organization)->create();
    OrganizationMembership::factory()->create(['organization_id' => $other->id, 'user_id' => $owner->id]);
    $owner->forceFill(['current_organization_id' => $organization->id])->save();

    $this->actingAs($owner)
        ->withSession(passwordConfirmedSession())
        ->delete(route('organization.destroy'))
        ->assertRedirectToRoute('dashboard')
        ->assertSessionHas(SessionKey::FLASH_DATA, [
            'toast' => ['type' => 'success', 'message' => __('Organization archived.')],
        ]);

    expect(Organization::withTrashed()->find($organization->id)?->trashed())->toBeTrue()
        ->and($owner->refresh()->current_organization_id)->toBe($other->id);
});

it('leaves members with no current organization when they have no other', function (): void {
    $organization = Organization::factory()->create();
    $owner = User::factory()->forOrganization($organization)->create();

    $this->actingAs($owner)->withSession(passwordConfirmedSession())->delete(route('organization.destroy'));

    expect($owner->refresh()->current_organization_id)->toBeNull();
});

it('refuses to archive a personal organization', function (): void {
    $organization = Organization::factory()->create(['personal' => true]);
    $owner = User::factory()->forOrganization($organization)->create();

    $this->actingAs($owner)
        ->withSession(passwordConfirmedSession())
        ->delete(route('organization.destroy'))
        ->assertSessionHasErrors('organization');

    expect($organization->refresh()->trashed())->toBeFalse();
});

it('forbids archiving without the owner permission', function (): void {
    $organization = Organization::factory()->create();
    $admin = User::factory()->forOrganization($organization, 'Admin')->create();

    $this->actingAs($admin)
        ->withSession(passwordConfirmedSession())
        ->delete(route('organization.destroy'))
        ->assertForbidden();

    expect($organization->refresh()->trashed())->toBeFalse();
});

it('asks for the password before archiving', function (): void {
    $organization = Organization::factory()->create();
    $owner = User::factory()->forOrganization($organization)->create();

    $this->actingAs($owner)
        ->delete(route('organization.destroy'))
        ->assertRedirectToRoute('password.confirm');

    expect($organization->refresh()->trashed())->toBeFalse();
});

it('lists archived organizations the user owns inside the window', function (): void {
    $mine = archivedOrganization(Organization::factory()->create(['name' => 'Mine']));
    $user = User::factory()->forOrganization($mine)->create();
    $expired = archivedOrganization(Organization::factory()->create(), 31);
    OrganizationMembership::factory()->create(['organization_id' => $expired->id, 'user_id' => $user->id]);
    archivedOrganization(Organization::factory()->create());

    $this->actingAs($user)
        ->get(route('organization-archived.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('organization/archived')
            ->has('organizations', 1)
            ->where('organizations.0.name', 'Mine'));
});

it('restores an archived organization for its owner', function (): void {
    $organization = Organization::factory()->create();
    $owner = User::factory()->forOrganization($organization)->create();
    archivedOrganization($organization);

    $this->actingAs($owner)
        ->patch(route('organization-archived.update', $organization->id))
        ->assertRedirectToRoute('organization-archived.index');

    expect($organization->refresh()->trashed())->toBeFalse();
});

it('forbids a non-owner member from restoring', function (): void {
    $organization = Organization::factory()->create();
    $admin = User::factory()->forOrganization($organization, 'Admin')->create();
    archivedOrganization($organization);

    $this->actingAs($admin)
        ->patch(route('organization-archived.update', $organization->id))
        ->assertForbidden();

    expect(Organization::withTrashed()->find($organization->id)?->trashed())->toBeTrue();
});

it('returns 404 when restoring an organization the user does not belong to', function (): void {
    $user = User::factory()->forOrganization(Organization::factory()->create())->create();
    $foreign = archivedOrganization(Organization::factory()->create());

    $this->actingAs($user)
        ->patch(route('organization-archived.update', $foreign->id))
        ->assertNotFound();
});

it('returns 404 when restoring past the retention window', function (): void {
    $organization = Organization::factory()->create();
    $owner = User::factory()->forOrganization($organization)->create();
    archivedOrganization($organization, 31);

    $this->actingAs($owner)
        ->patch(route('organization-archived.update', $organization->id))
        ->assertNotFound();

    expect(Organization::withTrashed()->find($organization->id)?->trashed())->toBeTrue();
});
