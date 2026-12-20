<?php

declare(strict_types=1);

use App\Models\Activity;
use App\Models\AiCreditLedgerEntry;
use App\Models\ApiToken;
use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\SavedSearch;
use App\Models\SupportAccessGrant;
use App\Models\User;
use App\Models\WaitlistEntry;
use App\Models\WebhookEndpoint;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\DB;

afterEach(function (): void {
    putenv('DEMO_RESET');
});

it('seeds three organizations with members, invitations, searches, credit, a grant and waitlist entries', function (): void {
    $this->seed(DemoSeeder::class);

    $demoUsers = User::query()->where('email', 'like', 'demo-%@example.com');

    expect(Organization::query()->where('personal', false)->count())->toBe(3)
        ->and($demoUsers->count())->toBe(3 + 4 + 6 + 3)
        ->and(OrganizationInvitation::withoutOrganizationScope()->whereNull('accepted_at')->count())->toBe(3)
        ->and(SavedSearch::withoutOrganizationScope()->count())->toBe(6)
        ->and(AiCreditLedgerEntry::withoutOrganizationScope()->count())->toBe(3)
        ->and(SupportAccessGrant::withoutOrganizationScope()->count())->toBe(1)
        ->and(WaitlistEntry::query()->count())->toBe(3)
        ->and(Organization::query()->whereNotNull('brand_primary_color')->count())->toBe(1)
        ->and(Organization::query()->whereNotNull('allowed_ip_ranges')->count())->toBe(1);

    $members = Organization::query()->where('personal', false)->get()->map(fn (Organization $organization): int => $organization->memberships()->count());

    expect($members->min())->toBeGreaterThanOrEqual(4)->and($members->max())->toBeLessThanOrEqual(8);
});

it('lets a seeded user sign in with the printed password', function (): void {
    $this->seed(DemoSeeder::class);

    $this->post('/login', ['email' => 'demo-acme-owner@example.com', 'password' => 'password']);

    expect(User::query()->where('email', 'demo-acme-owner@example.com')->sole()->email_verified_at)->not->toBeNull();
});

it('keeps every audit chain valid', function (): void {
    $this->seed(DemoSeeder::class);

    expect(Activity::withoutOrganizationScope()->count())->toBeGreaterThan(0);

    $this->artisan('audit:verify')->assertSuccessful();
});

it('never creates api tokens or webhook secrets', function (): void {
    $this->seed(DemoSeeder::class);

    expect(ApiToken::withoutOrganizationScope()->count())->toBe(0)
        ->and(WebhookEndpoint::withoutOrganizationScope()->count())->toBe(0);
});

it('refuses in production and writes nothing', function (): void {
    $this->app['env'] = 'production';

    expect(fn () => resolve(DemoSeeder::class)->run())->toThrow(RuntimeException::class, 'production');

    expect(User::query()->count())->toBe(0)->and(DB::table('organizations')->count())->toBe(0);
});

it('refuses a second run, and DEMO_RESET=1 replaces the data with a valid chain', function (): void {
    $this->seed(DemoSeeder::class);

    expect(fn () => $this->seed(DemoSeeder::class))->toThrow(RuntimeException::class, 'DEMO_RESET=1');

    putenv('DEMO_RESET=1');
    $this->seed(DemoSeeder::class);

    expect(User::query()->where('email', 'like', 'demo-%@example.com')->count())->toBe(16)
        ->and(Organization::query()->where('personal', false)->count())->toBe(3);

    $this->artisan('audit:verify')->assertSuccessful();
});
