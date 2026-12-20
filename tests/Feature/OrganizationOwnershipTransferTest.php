<?php

declare(strict_types=1);

use App\Models\Activity;
use App\Models\Organization;
use App\Models\User;
use App\Support\Impersonation;
use App\Support\OrganizationContext;

function roleOf(Organization $organization, User $user): ?string
{
    return resolve(OrganizationContext::class)->runAs(
        $organization,
        fn (): ?string => $user->fresh()?->getRoleNames()->first(),
    );
}

it('hands ownership to an active member and demotes the owner to admin', function (): void {
    $organization = Organization::factory()->create();
    $owner = User::factory()->forOrganization($organization)->create();
    $member = User::factory()->forOrganization($organization, 'Member')->create();
    $target = $organization->memberships()->where('user_id', $member->id)->sole();

    $this->actingAs($owner)
        ->post(route('organization-ownership-transfer.store'), ['membership' => $target->id, 'password' => 'password'])
        ->assertRedirectToRoute('organization-member.edit');

    expect(roleOf($organization, $member))->toBe('Owner')
        ->and(roleOf($organization, $owner))->toBe('Admin')
        ->and(Activity::query()->where('event', 'role_changed')->where('organization_id', $organization->id)->count())->toBe(2);
});

it('refuses a transfer by a non-owner', function (): void {
    $organization = Organization::factory()->create();
    User::factory()->forOrganization($organization)->create();
    $admin = User::factory()->forOrganization($organization, 'Admin')->create();
    $member = User::factory()->forOrganization($organization, 'Member')->create();
    $target = $organization->memberships()->where('user_id', $member->id)->sole();

    $this->actingAs($admin)
        ->post(route('organization-ownership-transfer.store'), ['membership' => $target->id, 'password' => 'password'])
        ->assertSessionHasErrors('membership');

    expect(roleOf($organization, $member))->toBe('Member');
});

it('answers 404 for a membership of another organization', function (): void {
    $organization = Organization::factory()->create();
    $owner = User::factory()->forOrganization($organization)->create();
    $foreignOrganization = Organization::factory()->create();
    $foreign = User::factory()->forOrganization($foreignOrganization)->create();
    $target = $foreignOrganization->memberships()->where('user_id', $foreign->id)->sole();

    $this->actingAs($owner)
        ->post(route('organization-ownership-transfer.store'), ['membership' => $target->id, 'password' => 'password'])
        ->assertNotFound();

    $this->actingAs($owner)
        ->post(route('organization-ownership-transfer.store'), ['membership' => fake()->uuid(), 'password' => 'password'])
        ->assertNotFound();

    $this->actingAs($owner)
        ->post(route('organization-ownership-transfer.store'), ['membership' => 'not-an-id', 'password' => 'password'])
        ->assertNotFound();
});

it('refuses a suspended target and the owner themselves', function (): void {
    $organization = Organization::factory()->create();
    $owner = User::factory()->forOrganization($organization)->create();
    $member = User::factory()->forOrganization($organization, 'Member')->create();
    $own = $organization->memberships()->where('user_id', $owner->id)->sole();
    $target = $organization->memberships()->where('user_id', $member->id)->sole();
    $target->forceFill(['status' => 'suspended'])->save();

    foreach ([$target, $own] as $membership) {
        $this->actingAs($owner)
            ->post(route('organization-ownership-transfer.store'), ['membership' => $membership->id, 'password' => 'password'])
            ->assertSessionHasErrors('membership');
    }

    expect(roleOf($organization, $owner))->toBe('Owner');
});

it('needs the right password', function (): void {
    $organization = Organization::factory()->create();
    $owner = User::factory()->forOrganization($organization)->create();
    $member = User::factory()->forOrganization($organization, 'Member')->create();
    $target = $organization->memberships()->where('user_id', $member->id)->sole();

    $this->actingAs($owner)
        ->post(route('organization-ownership-transfer.store'), ['membership' => $target->id, 'password' => 'wrong'])
        ->assertSessionHasErrors('password');
});

it('is forbidden while impersonating', function (): void {
    $organization = Organization::factory()->create();
    $owner = User::factory()->forOrganization($organization)->create();
    $member = User::factory()->forOrganization($organization, 'Member')->create();
    $target = $organization->memberships()->where('user_id', $member->id)->sole();

    $this->actingAs($owner)
        ->withSession([Impersonation::USER_KEY => $owner->id])
        ->post(route('organization-ownership-transfer.store'), ['membership' => $target->id, 'password' => 'password'])
        ->assertForbidden();
});
