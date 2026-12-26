<?php

declare(strict_types=1);

use App\Actions\ResolveBillingStanding;
use App\Enums\BillingStanding;
use App\Models\ImpersonationLog;
use App\Models\Organization;
use App\Models\Subscription;
use App\Models\User;
use App\Support\Impersonation;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia;

beforeEach(function (): void {
    config(['billing.enabled' => true, 'billing.past_due_grace_days' => 7]);

    $this->organization = Organization::factory()->create();
    $this->owner = User::factory()->forOrganization($this->organization)->create();
    User::factory()->forOrganization($this->organization)->create();
});

function subscribeWithStatus(Organization $organization, string $status, ?string $at = null): Subscription
{
    $subscription = Subscription::factory()->create(['organization_id' => $organization->id, 'stripe_status' => $status]);

    if ($at !== null) {
        $subscription->forceFill(['created_at' => $at, 'updated_at' => $at])->saveQuietly();
    }

    return $subscription;
}

function standingOf(Organization $organization): BillingStanding
{
    Cache::forget($organization->cacheKey('standing'));

    return resolve(ResolveBillingStanding::class)->handle($organization);
}

it('is Good with billing off, for no organization, for a personal organization and with no subscription', function (): void {
    subscribeWithStatus($this->organization, 'unpaid');

    config(['billing.enabled' => false]);
    expect(standingOf($this->organization))->toBe(BillingStanding::Good);

    config(['billing.enabled' => true]);
    expect(resolve(ResolveBillingStanding::class)->handle(null))->toBe(BillingStanding::Good);

    $personal = Organization::factory()->create(['personal' => true]);
    subscribeWithStatus($personal, 'unpaid');
    expect(standingOf($personal))->toBe(BillingStanding::Good);

    $free = Organization::factory()->create();
    expect(standingOf($free))->toBe(BillingStanding::Good);
});

it('maps each Stripe status to a standing', function (string $status, BillingStanding $expected): void {
    subscribeWithStatus($this->organization, $status);

    expect(standingOf($this->organization))->toBe($expected);
})->with([
    'active' => ['active', BillingStanding::Good],
    'trialing' => ['trialing', BillingStanding::Good],
    'canceled' => ['canceled', BillingStanding::Good],
    'past_due fresh' => ['past_due', BillingStanding::Grace],
    'incomplete fresh' => ['incomplete', BillingStanding::Grace],
    'unpaid' => ['unpaid', BillingStanding::Restricted],
    'incomplete_expired' => ['incomplete_expired', BillingStanding::Restricted],
]);

it('moves past_due and incomplete from Grace to Restricted when the grace days run out', function (): void {
    subscribeWithStatus($this->organization, 'past_due', now()->subDays(8)->toDateTimeString());
    expect(standingOf($this->organization))->toBe(BillingStanding::Restricted);

    $other = Organization::factory()->create();
    subscribeWithStatus($other, 'incomplete', now()->subDays(8)->toDateTimeString());
    expect(standingOf($other))->toBe(BillingStanding::Restricted);

    $recent = Organization::factory()->create();
    subscribeWithStatus($recent, 'past_due', now()->subDays(6)->toDateTimeString());
    expect(standingOf($recent))->toBe(BillingStanding::Grace);
});

it('keeps a subscription cancelled at period end Good until it ends', function (): void {
    Subscription::factory()->create(['organization_id' => $this->organization->id, 'stripe_status' => 'active', 'ends_at' => now()->addDays(3)]);

    expect(standingOf($this->organization))->toBe(BillingStanding::Good);
});

it('reads the newest subscription', function (): void {
    subscribeWithStatus($this->organization, 'unpaid', now()->subDays(30)->toDateTimeString());
    subscribeWithStatus($this->organization, 'active');

    expect(standingOf($this->organization))->toBe(BillingStanding::Good);
});

it('caches the standing for a minute', function (): void {
    $subscription = subscribeWithStatus($this->organization, 'active');
    expect(standingOf($this->organization))->toBe(BillingStanding::Good);

    $subscription->forceFill(['stripe_status' => 'unpaid'])->saveQuietly();

    expect(resolve(ResolveBillingStanding::class)->handle($this->organization))->toBe(BillingStanding::Good);

    Cache::forget($this->organization->cacheKey('standing'));

    expect(resolve(ResolveBillingStanding::class)->handle($this->organization))->toBe(BillingStanding::Restricted);
});

it('lets everything through while in Grace', function (): void {
    subscribeWithStatus($this->organization, 'past_due');

    $this->actingAs($this->owner)->patch(route('organization.update'), ['name' => 'Renamed', 'slug' => $this->organization->slug, 'require_two_factor' => false])
        ->assertRedirect(route('organization.edit'));

    expect($this->organization->refresh()->name)->toBe('Renamed');
});

it('lets a restricted organization read but sends its writes to billing', function (): void {
    subscribeWithStatus($this->organization, 'unpaid');

    $this->actingAs($this->owner)->get(route('organization.edit'))->assertOk();

    $this->actingAs($this->owner)->patch(route('organization.update'), ['name' => 'Renamed'])
        ->assertRedirect(url('settings/billing'));

    expect($this->organization->refresh()->name)->not->toBe('Renamed');
});

it('keeps sign-out, billing and the account open while restricted', function (): void {
    subscribeWithStatus($this->organization, 'unpaid');

    $this->actingAs($this->owner)->post(route('logout'))->assertRedirect(route('home'));

    $response = $this->actingAs($this->owner)->post(url('settings/billing/portal'));
    expect($response->headers->get('Location'))->not->toBe(url('settings/billing'));

    $this->actingAs($this->owner)->delete(route('user.destroy'), ['password' => 'password'])
        ->assertRedirect(route('home'));

    expect($this->owner->fresh())->toBeNull();
});

it('lets a member of a restricted organization switch to another one', function (): void {
    subscribeWithStatus($this->organization, 'unpaid');
    $member = User::factory()->forOrganization($this->organization, 'Member')->create();
    $other = Organization::factory()->create();
    $other->memberships()->create(['user_id' => $member->id, 'status' => 'active', 'joined_at' => now()]);

    $this->actingAs($member)->fromRoute('dashboard')
        ->put(route('organization-switch.update'), ['organization' => $other->id])
        ->assertRedirectToRoute('dashboard');

    expect($member->refresh()->current_organization_id)->toBe($other->id);
});

it('lets a member of a restricted organization leave it', function (): void {
    subscribeWithStatus($this->organization, 'unpaid');
    $member = User::factory()->forOrganization($this->organization, 'Member')->create();

    $this->actingAs($member)
        ->post(route('organization-leave.store'), ['password' => 'password'])
        ->assertRedirect();

    expect($this->organization->memberships()->where('user_id', $member->id)->exists())->toBeFalse();
});

it('lets a member of a restricted organization create a new one', function (): void {
    subscribeWithStatus($this->organization, 'unpaid');
    $member = User::factory()->forOrganization($this->organization, 'Member')->create();

    $this->actingAs($member)->fromRoute('organization.create')
        ->post(route('organization.store'), ['name' => 'Fresh Start'])
        ->assertRedirectToRoute('dashboard');

    expect(Organization::query()->where('name', 'Fresh Start')->exists())->toBeTrue();
});

it('lets a member of a restricted organization change their password and profile', function (): void {
    subscribeWithStatus($this->organization, 'unpaid');
    $member = User::factory()->forOrganization($this->organization, 'Member')->create(['password' => 'old-password']);

    $this->actingAs($member)->fromRoute('password.edit')
        ->put(route('password.update'), [
            'current_password' => 'old-password',
            'password' => 'new-password-123',
            'password_confirmation' => 'new-password-123',
        ])
        ->assertRedirectToRoute('password.edit');

    expect(Hash::check('new-password-123', $member->refresh()->password))->toBeTrue();

    $this->actingAs($member)->fromRoute('user-profile.edit')
        ->patch(route('user-profile.update'), ['name' => 'Renamed Member', 'email' => $member->email])
        ->assertRedirectToRoute('user-profile.edit');

    expect($member->refresh()->name)->toBe('Renamed Member');
});

it('lets a member of a restricted organization set their locale and enrol two-factor', function (): void {
    subscribeWithStatus($this->organization, 'unpaid');
    $member = User::factory()->forOrganization($this->organization, 'Member')->create();

    $this->actingAs($member)->put(route('user-locale.update'), ['locale' => 'nl'])->assertRedirect();

    expect($member->refresh()->locale)->toBe('nl');

    $this->actingAs($member)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->post(route('two-factor.enable'))
        ->assertRedirect();

    expect($member->refresh()->two_factor_secret)->not->toBeNull();
});

it('lets a member of a restricted organization use private broadcast channels', function (): void {
    subscribeWithStatus($this->organization, 'unpaid');
    $member = User::factory()->forOrganization($this->organization, 'Member')->create();

    config()->set('broadcasting.default', 'reverb');
    config()->set('broadcasting.connections.reverb.key', 'test-key');
    config()->set('broadcasting.connections.reverb.secret', 'test-secret');
    config()->set('broadcasting.connections.reverb.app_id', 'test-app');
    require base_path('routes/channels.php');

    $this->actingAs($member)
        ->postJson('/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => 'private-organization.'.$this->organization->id,
        ])
        ->assertOk();
});

it('lets an impersonator leave a restricted organization', function (): void {
    subscribeWithStatus($this->organization, 'unpaid');
    $admin = User::factory()->superAdmin()->create();
    $log = ImpersonationLog::factory()->create([
        'impersonator_user_id' => $admin->id,
        'impersonated_user_id' => $this->owner->id,
    ]);

    $this->actingAs($this->owner)
        ->withSession([Impersonation::USER_KEY => $admin->id, Impersonation::LOG_KEY => $log->id])
        ->delete(route('user-impersonation.destroy'))
        ->assertRedirectToRoute('dashboard');

    $this->assertAuthenticatedAs($admin);
});

it('still sends an organization write by a member of a restricted organization to billing', function (): void {
    subscribeWithStatus($this->organization, 'unpaid');
    $member = User::factory()->forOrganization($this->organization, 'Member')->create();

    $this->actingAs($member)->patch(route('organization.update'), ['name' => 'Renamed'])
        ->assertRedirect(url('settings/billing'));
});

it('does not gate the Stripe webhook route', function (): void {
    subscribeWithStatus($this->organization, 'unpaid');

    $this->post(route('billing.webhook'))->assertNotFound();
});

it('answers a restricted API write with 402 and lets a read through', function (): void {
    subscribeWithStatus($this->organization, 'unpaid');
    [, $bearer] = apiBearer($this->organization, ['read:users', 'write:organization-invitations'], $this->owner);

    $this->withHeader('Authorization', $bearer)->getJson('/api/v1/users')->assertOk();

    $this->withHeader('Authorization', $bearer)->postJson('/api/v1/organization-invitations', ['email' => 'a@example.com'])
        ->assertStatus(402)
        ->assertJsonPath('code', 'billing_restricted');
});

it('shares the standing with every page', function (): void {
    subscribeWithStatus($this->organization, 'past_due');

    $this->actingAs($this->owner)->get(route('organization.edit'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('billing.standing', 'grace'));
});

it('shares Good when billing is off', function (): void {
    config(['billing.enabled' => false]);

    $this->actingAs($this->owner)->get(route('organization.edit'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('billing.standing', 'good'));
});
