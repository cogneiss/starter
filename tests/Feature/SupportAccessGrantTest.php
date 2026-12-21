<?php

declare(strict_types=1);

use App\Models\Activity;
use App\Models\ImpersonationLog;
use App\Models\Organization;
use App\Models\SupportAccessGrant;
use App\Models\User;

beforeEach(function (): void {
    $this->freezeSecond();

    $this->organization = Organization::factory()->create();
    $this->owner = User::factory()->forOrganization($this->organization)->create();
});

it('grants access for the chosen number of hours with a note', function (): void {
    $this->actingAs($this->owner)
        ->post(route('support-access.store'), ['hours' => 6, 'note' => 'Debug the import'])
        ->assertRedirect(route('support-access.index'));

    $grant = SupportAccessGrant::withoutOrganizationScope()->sole();

    expect($grant->organization_id)->toBe($this->organization->id)
        ->and($grant->granted_by_id)->toBe($this->owner->id)
        ->and($grant->note)->toBe('Debug the import')
        ->and($grant->expires_at->equalTo(now()->addHours(6)))->toBeTrue();
});

it('extends the active grant instead of adding a second one', function (): void {
    $this->actingAs($this->owner)->post(route('support-access.store'), ['hours' => 2]);
    $this->actingAs($this->owner)->post(route('support-access.store'), ['hours' => 10]);

    $grant = SupportAccessGrant::withoutOrganizationScope()->sole();

    expect($grant->expires_at->equalTo(now()->addHours(10)))->toBeTrue();
});

it('keeps the earlier note when a grant is extended without one', function (): void {
    $this->actingAs($this->owner)->post(route('support-access.store'), ['hours' => 2, 'note' => 'First']);
    $this->actingAs($this->owner)->post(route('support-access.store'), ['hours' => 3]);

    expect(SupportAccessGrant::withoutOrganizationScope()->sole()->note)->toBe('First');
});

it('refuses a duration outside one hour and the configured maximum', function (int $hours): void {
    $this->actingAs($this->owner)
        ->post(route('support-access.store'), ['hours' => $hours])
        ->assertSessionHasErrors('hours');

    expect(SupportAccessGrant::withoutOrganizationScope()->exists())->toBeFalse();
})->with([0, 73]);

it('revokes a grant and keeps the row', function (): void {
    $grant = SupportAccessGrant::factory()->create(['organization_id' => $this->organization->id]);

    $this->actingAs($this->owner)
        ->delete(route('support-access.destroy', $grant))
        ->assertRedirect(route('support-access.index'));

    $grant = $grant->fresh();

    expect($grant->revoked_at)->not->toBeNull()
        ->and($grant->revoked_by_id)->toBe($this->owner->id)
        ->and($grant->isActive())->toBeFalse();
});

it('keeps the first revocation stamp when a grant is revoked twice', function (): void {
    $grant = SupportAccessGrant::factory()->revoked()->create(['organization_id' => $this->organization->id]);

    $this->actingAs($this->owner)->delete(route('support-access.destroy', $grant));

    expect($grant->fresh()->revoked_by_id)->toBeNull();
});

it('writes activity entries for the grant and the revocation', function (): void {
    $this->actingAs($this->owner)->post(route('support-access.store'), ['hours' => 1]);
    $grant = SupportAccessGrant::withoutOrganizationScope()->sole();
    $this->actingAs($this->owner)->delete(route('support-access.destroy', $grant));

    $events = Activity::withoutOrganizationScope()
        ->where('subject_id', $grant->id)
        ->pluck('event')
        ->all();

    expect($events)->toContain('created')->toContain('updated');
});

it('answers 404 for another organizations grant', function (): void {
    $foreign = SupportAccessGrant::factory()->create();

    $this->actingAs($this->owner)
        ->delete(route('support-access.destroy', $foreign))
        ->assertNotFound();

    expect($foreign->fresh()->revoked_at)->toBeNull();
});

it('refuses a member without the permission', function (): void {
    $member = User::factory()->forOrganization($this->organization, 'Member')->create();
    $grant = SupportAccessGrant::factory()->create(['organization_id' => $this->organization->id]);

    $this->actingAs($member)->get(route('support-access.index'))->assertForbidden();
    $this->actingAs($member)->post(route('support-access.store'), ['hours' => 1])->assertForbidden();
    $this->actingAs($member)->delete(route('support-access.destroy', $grant))->assertForbidden();
});

it('lists grants with the staff who used them, for this organization only', function (): void {
    $staff = User::factory()->superAdmin()->create(['name' => 'Sam Support']);
    $grant = SupportAccessGrant::factory()->create(['organization_id' => $this->organization->id]);
    ImpersonationLog::factory()->create([
        'impersonator_user_id' => $staff->id,
        'impersonated_user_id' => $this->owner->id,
        'organization_id' => $this->organization->id,
        'support_access_grant_id' => $grant->id,
    ]);
    SupportAccessGrant::factory()->create();

    $this->actingAs($this->owner)
        ->get(route('support-access.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('organization/support-access')
            ->has('grants', 1)
            ->where('grants.0.id', $grant->id)
            ->where('grants.0.active', true)
            ->where('grants.0.uses.0.staffName', 'Sam Support')
            ->where('maxHours', 72));
});

it('reports an expired grant as inactive', function (): void {
    $grant = SupportAccessGrant::factory()->expired()->create(['organization_id' => $this->organization->id]);

    expect($grant->isActive())->toBeFalse()
        ->and(SupportAccessGrant::activeFor($this->organization->id))->toBeNull()
        ->and(SupportAccessGrant::activeFor(null))->toBeNull();
});

it('names the user who revoked a grant', function (): void {
    $grant = SupportAccessGrant::factory()->create(['organization_id' => $this->organization->id]);

    $this->actingAs($this->owner)->delete(route('support-access.destroy', $grant));

    expect($grant->fresh()->revokedBy->is($this->owner))->toBeTrue();
});
