<?php

declare(strict_types=1);

use App\Actions\ArchiveOrganization;
use App\Actions\AssessApiTokenRisk;
use App\Enums\ActivityRisk;
use App\Enums\KnownFeatures;
use App\Models\ApiRequestLog;
use App\Models\Organization;
use App\Models\User;
use App\Notifications\ApiRiskDigest;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Laravel\Pennant\Feature;

/**
 * The risk rating: three rules over the last 24 hours of the request log,
 * computed on read, shown to the organization and mailed to platform admins.
 */
beforeEach(function (): void {
    $this->organization = Organization::factory()->create();
    $this->member = User::factory()->forOrganization($this->organization)->create();
    [$this->token] = apiBearer($this->organization, user: $this->member);
});

/**
 * @param  array<string, mixed>  $attributes
 */
function logRequests(Organization $organization, string $tokenId, int $count, array $attributes = []): void
{
    ApiRequestLog::factory()->count($count)->create([
        'organization_id' => $organization->id,
        'api_token_id' => $tokenId,
        ...$attributes,
    ]);
}

function assessRisks(?Organization $organization = null): array
{
    return resolve(AssessApiTokenRisk::class)->handle($organization);
}

it('rates the throttled rule at its threshold and not below it', function (int $throttled, ?string $reason): void {
    logRequests($this->organization, $this->token->id, 100 - $throttled);
    logRequests($this->organization, $this->token->id, $throttled, ['status' => 429]);

    $risks = assessRisks();

    expect($risks)->toHaveCount($reason === null ? 0 : 1);

    if ($reason !== null) {
        expect($risks[0]->rating)->toBe(ActivityRisk::Watch)
            ->and($risks[0]->reasons)->toBe([$reason])
            ->and($risks[0]->tokenName)->toBe($this->token->name)
            ->and($risks[0]->organizationName)->toBe($this->organization->name);
    }
})->with([
    'below' => [9, null],
    'at' => [10, 'api_risk.reason.throttled'],
]);

it('rates the refused rule at its threshold and not below it', function (int $refused, ?string $reason): void {
    logRequests($this->organization, $this->token->id, 100 - $refused);
    logRequests($this->organization, $this->token->id, intdiv($refused, 2), ['status' => 403]);
    logRequests($this->organization, $this->token->id, $refused - intdiv($refused, 2), ['status' => 404]);

    expect(array_map(fn ($risk): array => $risk->reasons, assessRisks()))->toBe($reason === null ? [] : [[$reason]]);
})->with([
    'below' => [24, null],
    'at' => [25, 'api_risk.reason.refused'],
]);

it('rates the sustained rule against the tier limit and not below it', function (int $requests, bool $flagged): void {
    config()->set('api.rate_tiers.tiers.standard.per_token', 1);
    config()->set('api.risk.sustained', 0.1);

    logRequests($this->organization, $this->token->id, $requests);

    expect(array_map(fn ($risk): array => $risk->reasons, assessRisks()))->toBe($flagged ? [['api_risk.reason.sustained']] : []);
})->with([
    'below' => [143, false],
    'at' => [144, true],
]);

it('never flags fewer than 100 requests', function (): void {
    logRequests($this->organization, $this->token->id, 99, ['status' => 429]);

    expect(assessRisks())->toBe([]);
});

it('calls a token suspicious when two rules are met', function (): void {
    logRequests($this->organization, $this->token->id, 55);
    logRequests($this->organization, $this->token->id, 15, ['status' => 429]);
    logRequests($this->organization, $this->token->id, 30, ['status' => 404]);

    $risks = assessRisks();

    expect($risks)->toHaveCount(1)
        ->and($risks[0]->rating)->toBe(ActivityRisk::Suspicious)
        ->and($risks[0]->reasons)->toBe(['api_risk.reason.throttled', 'api_risk.reason.refused']);
});

it('ignores rows older than 24 hours', function (): void {
    logRequests($this->organization, $this->token->id, 100, ['status' => 429, 'created_at' => now()->subHours(25)]);

    expect(assessRisks())->toBe([]);
});

it('skips a deleted token and a request without one', function (): void {
    logRequests($this->organization, $this->token->id, 100, ['status' => 429]);
    ApiRequestLog::factory()->count(100)->create(['organization_id' => $this->organization->id, 'api_token_id' => null, 'status' => 429]);
    $this->token->delete();

    expect(assessRisks())->toBe([]);
});

it('asks the pro tier for more volume before sustained applies', function (): void {
    config()->set('api.rate_tiers.tiers.standard.per_token', 1);
    config()->set('api.rate_tiers.tiers.pro.per_token', 2);
    config()->set('api.risk.sustained', 0.1);
    Feature::for($this->organization)->activate(KnownFeatures::API_RATE_TIER, 'pro');

    logRequests($this->organization, $this->token->id, 150);

    expect(assessRisks())->toBe([]);
});

it('falls back to the default tier for an unknown tier name', function (): void {
    config()->set('api.rate_tiers.tiers.standard.per_token', 1);
    config()->set('api.risk.sustained', 0.1);
    Feature::for($this->organization)->activate(KnownFeatures::API_RATE_TIER, 'mystery');

    logRequests($this->organization, $this->token->id, 150);

    expect(assessRisks())->toHaveCount(1);
});

it('treats a tier whose config is malformed as having no limit', function (): void {
    config()->set('api.rate_tiers.tiers.standard', 'broken');
    config()->set('api.risk.min_requests', 1);

    logRequests($this->organization, $this->token->id, 1);

    expect(assessRisks())->toHaveCount(1);
});

it('narrows to one organization when given one', function (): void {
    $other = Organization::factory()->create();
    [$otherToken] = apiBearer($other);

    logRequests($this->organization, $this->token->id, 100, ['status' => 429]);
    logRequests($other, $otherToken->id, 100, ['status' => 429]);

    expect(assessRisks())->toHaveCount(2)
        ->and(assessRisks($other))->toHaveCount(1)
        ->and(assessRisks($other)[0]->organizationName)->toBe($other->name);
});

it('shows the section on the usage page for the bound organization only', function (): void {
    $other = Organization::factory()->create();
    [$otherToken] = apiBearer($other);

    logRequests($this->organization, $this->token->id, 100, ['status' => 429]);
    logRequests($other, $otherToken->id, 100, ['status' => 429]);

    $this->actingAs($this->member)
        ->get('/settings/organization/api-usage')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->count('risks', 1)
            ->where('risks.0.tokenName', $this->token->name)
            ->where('risks.0.rating', 'watch'));
});

it('sends no risks to the page when every token is ok', function (): void {
    logRequests($this->organization, $this->token->id, 5);

    $this->actingAs($this->member)
        ->get('/settings/organization/api-usage')
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->count('risks', 0));
});

it('mails the digest to active platform admins only', function (): void {
    Notification::fake();
    $admin = User::factory()->create(['is_super_admin' => true]);
    $disabled = User::factory()->create(['is_super_admin' => true, 'is_active' => false]);

    logRequests($this->organization, $this->token->id, 100, ['status' => 429]);

    $this->artisan('api:report-risk')->assertSuccessful();

    Notification::assertSentTo($admin, ApiRiskDigest::class);
    Notification::assertNotSentTo([$disabled, $this->member], ApiRiskDigest::class);
});

it('sends nothing when every token is ok', function (): void {
    Notification::fake();
    User::factory()->create(['is_super_admin' => true]);

    logRequests($this->organization, $this->token->id, 5);

    $this->artisan('api:report-risk')->assertSuccessful();

    Notification::assertNothingSent();
});

it('sends nothing when the switch is off', function (): void {
    Notification::fake();
    config()->set('api.risk.digest', false);
    User::factory()->create(['is_super_admin' => true]);

    logRequests($this->organization, $this->token->id, 100, ['status' => 429]);

    $this->artisan('api:report-risk')->assertSuccessful();

    Notification::assertNothingSent();
});

it('writes the digest with names and reasons and no token hash', function (): void {
    $admin = User::factory()->create(['is_super_admin' => true]);

    logRequests($this->organization, $this->token->id, 100, ['status' => 429]);

    $mail = new ApiRiskDigest(assessRisks())->toMail($admin);
    $text = $mail->subject.' '.implode(' ', $mail->introLines);

    expect(new ApiRiskDigest([])->via($admin))->toBe(['mail'])
        ->and($text)->toContain($this->organization->name)
        ->and($text)->toContain($this->token->name)
        ->and($text)->toContain(__('ui.api_risk.reason.throttled'))
        ->and($text)->not->toContain($this->token->getRawOriginal('token'));
});

it('still mails the digest when an organization with logged requests was archived', function (): void {
    Notification::fake();
    $admin = User::factory()->create(['is_super_admin' => true]);
    $other = Organization::factory()->create();
    [$noisy] = apiBearer($other);

    logRequests($this->organization, $this->token->id, 1);
    resolve(ArchiveOrganization::class)->handle($this->organization);
    logRequests($other, $noisy->id, 100, ['status' => 429]);

    $this->artisan('api:report-risk')->assertSuccessful();

    Notification::assertSentTo($admin, ApiRiskDigest::class, fn (ApiRiskDigest $digest): bool => str_contains(
        implode(' ', $digest->toMail($admin)->introLines),
        $noisy->name,
    ));
});

it('keeps customer-controlled names from rendering as links or images in the digest', function (): void {
    $admin = User::factory()->create(['is_super_admin' => true]);
    $this->token->forceFill(['name' => '[Rotate your key](https://evil.test/login)'])->saveQuietly();
    $this->organization->forceFill(['name' => '![x](https://evil.test/p.png)'])->saveQuietly();

    logRequests($this->organization, $this->token->id, 100, ['status' => 429]);

    $html = (string) new ApiRiskDigest(assessRisks())->toMail($admin)->render();

    expect($html)->toContain('evil.test')
        ->and($html)->not->toContain('<a href="https://evil.test')
        ->and($html)->not->toContain('<img src="https://evil.test');
});
