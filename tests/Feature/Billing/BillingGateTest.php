<?php

declare(strict_types=1);

use App\Actions\ResolveBillingStanding;
use App\Enums\BillingStanding;
use App\Models\Organization;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia;

beforeEach(function (): void {
    config(['billing.enabled' => true, 'billing.past_due_grace_days' => 7]);

    $this->organization = Organization::factory()->create();
    $this->owner = User::factory()->forOrganization($this->organization)->create();
});

function subscribe(Organization $organization, string $status, ?string $at = null): Subscription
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
    subscribe($this->organization, 'unpaid');

    config(['billing.enabled' => false]);
    expect(standingOf($this->organization))->toBe(BillingStanding::Good);

    config(['billing.enabled' => true]);
    expect(resolve(ResolveBillingStanding::class)->handle(null))->toBe(BillingStanding::Good);

    $personal = Organization::factory()->create(['personal' => true]);
    subscribe($personal, 'unpaid');
    expect(standingOf($personal))->toBe(BillingStanding::Good);

    $free = Organization::factory()->create();
    expect(standingOf($free))->toBe(BillingStanding::Good);
});

it('maps each Stripe status to a standing', function (string $status, BillingStanding $expected): void {
    subscribe($this->organization, $status);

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
    subscribe($this->organization, 'past_due', now()->subDays(8)->toDateTimeString());
    expect(standingOf($this->organization))->toBe(BillingStanding::Restricted);

    $other = Organization::factory()->create();
    subscribe($other, 'incomplete', now()->subDays(8)->toDateTimeString());
    expect(standingOf($other))->toBe(BillingStanding::Restricted);

    $recent = Organization::factory()->create();
    subscribe($recent, 'past_due', now()->subDays(6)->toDateTimeString());
    expect(standingOf($recent))->toBe(BillingStanding::Grace);
});

it('keeps a subscription cancelled at period end Good until it ends', function (): void {
    Subscription::factory()->create(['organization_id' => $this->organization->id, 'stripe_status' => 'active', 'ends_at' => now()->addDays(3)]);

    expect(standingOf($this->organization))->toBe(BillingStanding::Good);
});

it('reads the newest subscription', function (): void {
    subscribe($this->organization, 'unpaid', now()->subDays(30)->toDateTimeString());
    subscribe($this->organization, 'active');

    expect(standingOf($this->organization))->toBe(BillingStanding::Good);
});

it('caches the standing for a minute', function (): void {
    $subscription = subscribe($this->organization, 'active');
    expect(standingOf($this->organization))->toBe(BillingStanding::Good);

    $subscription->forceFill(['stripe_status' => 'unpaid'])->saveQuietly();

    expect(resolve(ResolveBillingStanding::class)->handle($this->organization))->toBe(BillingStanding::Good);

    Cache::forget($this->organization->cacheKey('standing'));

    expect(resolve(ResolveBillingStanding::class)->handle($this->organization))->toBe(BillingStanding::Restricted);
});

it('lets everything through while in Grace', function (): void {
    subscribe($this->organization, 'past_due');

    $this->actingAs($this->owner)->patch(route('organization.update'), ['name' => 'Renamed', 'slug' => $this->organization->slug, 'require_two_factor' => false])
        ->assertRedirect(route('organization.edit'));

    expect($this->organization->refresh()->name)->toBe('Renamed');
});

it('lets a restricted organization read but sends its writes to billing', function (): void {
    subscribe($this->organization, 'unpaid');

    $this->actingAs($this->owner)->get(route('organization.edit'))->assertOk();

    $this->actingAs($this->owner)->patch(route('organization.update'), ['name' => 'Renamed'])
        ->assertRedirect(url('settings/billing'));

    expect($this->organization->refresh()->name)->not->toBe('Renamed');
});

it('keeps sign-out, billing and the account open while restricted', function (): void {
    subscribe($this->organization, 'unpaid');

    $this->actingAs($this->owner)->post(route('logout'))->assertRedirect(route('home'));

    $response = $this->actingAs($this->owner)->post(url('settings/billing/portal'));
    expect($response->headers->get('Location'))->not->toBe(url('settings/billing'));

    $response = $this->actingAs($this->owner)->delete(route('user.destroy'), ['password' => 'password']);
    expect($response->headers->get('Location'))->not->toBe(url('settings/billing'));
});

it('does not gate the Stripe webhook route', function (): void {
    subscribe($this->organization, 'unpaid');

    $this->post(route('billing.webhook'))->assertNotFound();
});

it('answers a restricted API write with 402 and lets a read through', function (): void {
    subscribe($this->organization, 'unpaid');
    [, $bearer] = apiBearer($this->organization, ['read:users', 'write:organization-invitations'], $this->owner);

    $this->withHeader('Authorization', $bearer)->getJson('/api/v1/users')->assertOk();

    $this->withHeader('Authorization', $bearer)->postJson('/api/v1/organization-invitations', ['email' => 'a@example.com'])
        ->assertStatus(402)
        ->assertJsonPath('code', 'billing_restricted');
});

it('shares the standing with every page', function (): void {
    subscribe($this->organization, 'past_due');

    $this->actingAs($this->owner)->get(route('organization.edit'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('billing.standing', 'grace'));
});

it('shares Good when billing is off', function (): void {
    config(['billing.enabled' => false]);

    $this->actingAs($this->owner)->get(route('organization.edit'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('billing.standing', 'good'));
});
