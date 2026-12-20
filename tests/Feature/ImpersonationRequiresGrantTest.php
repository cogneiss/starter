<?php

declare(strict_types=1);

use App\Models\ImpersonationLog;
use App\Models\Organization;
use App\Models\SupportAccessGrant;
use App\Models\User;
use App\Support\Impersonation;

beforeEach(function (): void {
    config()->set('features.defaults.impersonation-enabled', true);
    config()->set('impersonation.require_customer_grant', true);

    $this->organization = Organization::factory()->create();
    $this->target = User::factory()->forOrganization($this->organization)->create();
    $this->admin = User::factory()->superAdmin()->create();
});

function startedUnderGrant(User $admin, User $target, SupportAccessGrant $grant): ImpersonationLog
{
    return ImpersonationLog::factory()->create([
        'impersonator_user_id' => $admin->id,
        'impersonated_user_id' => $target->id,
        'organization_id' => $target->current_organization_id,
        'support_access_grant_id' => $grant->id,
    ]);
}

it('refuses to start without a grant', function (): void {
    $this->actingAs($this->admin)
        ->post(route('user-impersonation.store', $this->target))
        ->assertForbidden()
        ->assertSessionMissing(Impersonation::USER_KEY);

    expect(ImpersonationLog::query()->exists())->toBeFalse();
});

it('refuses to start for a target without an organization', function (): void {
    $this->actingAs($this->admin)
        ->post(route('user-impersonation.store', User::factory()->create()))
        ->assertForbidden();
});

it('starts under an active grant and links it on the log', function (): void {
    $grant = SupportAccessGrant::factory()->create(['organization_id' => $this->organization->id]);

    $this->actingAs($this->admin)
        ->post(route('user-impersonation.store', $this->target))
        ->assertRedirectToRoute('dashboard');

    expect(ImpersonationLog::query()->sole()->support_access_grant_id)->toBe($grant->id);
});

it('refuses to start under an expired grant', function (): void {
    SupportAccessGrant::factory()->expired()->create(['organization_id' => $this->organization->id]);

    $this->actingAs($this->admin)
        ->post(route('user-impersonation.store', $this->target))
        ->assertForbidden();
});

it('refuses to start under a revoked grant', function (): void {
    SupportAccessGrant::factory()->revoked()->create(['organization_id' => $this->organization->id]);

    $this->actingAs($this->admin)
        ->post(route('user-impersonation.store', $this->target))
        ->assertForbidden();
});

it('ignores a grant that belongs to another organization', function (): void {
    SupportAccessGrant::factory()->create();

    $this->actingAs($this->admin)
        ->post(route('user-impersonation.store', $this->target))
        ->assertForbidden();
});

it('starts with no grant when the config does not require one', function (): void {
    config()->set('impersonation.require_customer_grant', false);

    $this->actingAs($this->admin)
        ->post(route('user-impersonation.store', $this->target))
        ->assertRedirectToRoute('dashboard');

    expect(ImpersonationLog::query()->sole()->support_access_grant_id)->toBeNull();
});

it('keeps an impersonation going while its grant is active', function (): void {
    $grant = SupportAccessGrant::factory()->create(['organization_id' => $this->organization->id]);
    $log = startedUnderGrant($this->admin, $this->target, $grant);

    $this->actingAs($this->target)
        ->withSession([Impersonation::USER_KEY => $this->admin->id, Impersonation::LOG_KEY => $log->id])
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSessionHas(Impersonation::USER_KEY);
});

it('ends an impersonation whose grant was revoked mid-session', function (): void {
    $grant = SupportAccessGrant::factory()->create(['organization_id' => $this->organization->id]);
    $log = startedUnderGrant($this->admin, $this->target, $grant);
    $grant->forceFill(['revoked_at' => now()])->save();

    $this->actingAs($this->target)
        ->withSession([Impersonation::USER_KEY => $this->admin->id, Impersonation::LOG_KEY => $log->id])
        ->get(route('dashboard'))
        ->assertRedirectToRoute('dashboard')
        ->assertSessionMissing(Impersonation::USER_KEY);

    $this->assertAuthenticatedAs($this->admin);

    expect($log->fresh()->ended_at)->not->toBeNull();
});

it('ends an impersonation whose grant expired', function (): void {
    $grant = SupportAccessGrant::factory()->create(['organization_id' => $this->organization->id]);
    $log = startedUnderGrant($this->admin, $this->target, $grant);

    $this->travel(25)->hours();

    $this->actingAs($this->target)
        ->withSession([Impersonation::USER_KEY => $this->admin->id, Impersonation::LOG_KEY => $log->id])
        ->get(route('dashboard'))
        ->assertRedirectToRoute('dashboard')
        ->assertSessionMissing(Impersonation::USER_KEY);
});

it('ends an impersonation whose session moved to an organization without a grant', function (): void {
    $grant = SupportAccessGrant::factory()->create(['organization_id' => $this->organization->id]);
    $log = startedUnderGrant($this->admin, $this->target, $grant);
    $other = Organization::factory()->create();
    $this->target->forceFill(['current_organization_id' => $other->id])->save();

    $this->actingAs($this->target)
        ->withSession([Impersonation::USER_KEY => $this->admin->id, Impersonation::LOG_KEY => $log->id])
        ->get(route('dashboard'))
        ->assertRedirectToRoute('dashboard')
        ->assertSessionMissing(Impersonation::USER_KEY);
});

it('ends an impersonation that has no grant when one is required', function (): void {
    $log = ImpersonationLog::factory()->create([
        'impersonator_user_id' => $this->admin->id,
        'impersonated_user_id' => $this->target->id,
    ]);

    $this->actingAs($this->target)
        ->withSession([Impersonation::USER_KEY => $this->admin->id, Impersonation::LOG_KEY => $log->id])
        ->get(route('dashboard'))
        ->assertSessionMissing(Impersonation::USER_KEY);
});

it('blocks the organization switch while impersonating', function (): void {
    $grant = SupportAccessGrant::factory()->create(['organization_id' => $this->organization->id]);
    $log = startedUnderGrant($this->admin, $this->target, $grant);
    $other = Organization::factory()->create();

    $this->actingAs($this->target)
        ->withSession([Impersonation::USER_KEY => $this->admin->id, Impersonation::LOG_KEY => $log->id])
        ->put(route('organization-switch.update'), ['organization' => $other->id])
        ->assertForbidden();

    expect($this->target->fresh()->current_organization_id)->toBe($this->organization->id);
});

it('leaves ordinary sessions alone', function (): void {
    $this->actingAs($this->target)->get(route('dashboard'))->assertOk();
});
