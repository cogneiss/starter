<?php

declare(strict_types=1);

use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\User;
use App\Support\Impersonation;
use App\Support\OrganizationContext;

it('lets a member leave and moves them to another organization', function (): void {
    $organization = Organization::factory()->create();
    $other = Organization::factory()->create();
    User::factory()->forOrganization($organization)->create();
    $member = User::factory()->forOrganization($other, 'Member')->create();
    OrganizationMembership::factory()->create(['organization_id' => $organization->id, 'user_id' => $member->id]);
    resolve(OrganizationContext::class)->runAs($organization, fn () => $member->assignRole('Member'));
    $member->forceFill(['current_organization_id' => $organization->id])->save();

    $this->actingAs($member)
        ->post(route('organization-leave.store'), ['password' => 'password'])
        ->assertRedirectToRoute('dashboard');

    expect($organization->memberships()->where('user_id', $member->id)->exists())->toBeFalse()
        ->and($member->fresh()?->current_organization_id)->toBe($other->id);
});

it('clears the current organization when nothing is left', function (): void {
    $organization = Organization::factory()->create();
    $owner = User::factory()->forOrganization($organization)->create();
    $member = User::factory()->forOrganization($organization, 'Member')->create();

    $this->actingAs($member)
        ->post(route('organization-leave.store'), ['password' => 'password'])
        ->assertRedirect();

    expect($member->fresh()?->current_organization_id)->toBeNull();
    expect($owner->fresh())->not->toBeNull();
});

it('refuses the last active owner', function (): void {
    $organization = Organization::factory()->create();
    $owner = User::factory()->forOrganization($organization)->create();

    $this->actingAs($owner)
        ->post(route('organization-leave.store'), ['password' => 'password'])
        ->assertSessionHasErrors('membership');

    expect($organization->memberships()->where('user_id', $owner->id)->exists())->toBeTrue();
});

it('refuses leaving a personal organization', function (): void {
    $organization = Organization::factory()->create(['personal' => true]);
    $owner = User::factory()->forOrganization($organization)->create();
    User::factory()->forOrganization($organization)->create();

    $this->actingAs($owner)
        ->post(route('organization-leave.store'), ['password' => 'password'])
        ->assertSessionHasErrors('membership');

    expect($organization->memberships()->where('user_id', $owner->id)->exists())->toBeTrue();
});

it('needs the right password', function (): void {
    $organization = Organization::factory()->create();
    User::factory()->forOrganization($organization)->create();
    $member = User::factory()->forOrganization($organization, 'Member')->create();

    $this->actingAs($member)
        ->post(route('organization-leave.store'), ['password' => 'wrong'])
        ->assertSessionHasErrors('password');

    expect($organization->memberships()->where('user_id', $member->id)->exists())->toBeTrue();
});

it('is forbidden while impersonating', function (): void {
    $organization = Organization::factory()->create();
    User::factory()->forOrganization($organization)->create();
    $member = User::factory()->forOrganization($organization, 'Member')->create();

    $this->actingAs($member)
        ->withSession([Impersonation::USER_KEY => $member->id])
        ->post(route('organization-leave.store'), ['password' => 'password'])
        ->assertForbidden();
});
