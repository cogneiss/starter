<?php

declare(strict_types=1);

use App\Enums\AiAuditStatus;
use App\Enums\PlatformSettingKey;
use App\Exceptions\AiPlatformDisabledException;
use App\Mcp\Servers\StarterAiServer;
use App\Mcp\Tools\ListRecords;
use App\Models\AiAuditLog;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\User;
use App\Support\AiAvailability;
use App\Support\OrganizationContext;
use App\Support\PlatformSettings;
use Tests\Fixtures\Ai\KernelFixtureAgent;

/**
 * @return array{0: User, 1: Organization}
 */
function killSwitchMember(): array
{
    $membership = OrganizationMembership::factory()->create();

    return [$membership->user, $membership->organization];
}

it('refuses every run with a blocked audit row and no provider call when the switch is on', function (): void {
    [$user, $organization] = killSwitchMember();

    resolve(PlatformSettings::class)->set(PlatformSettingKey::AiKillSwitch, true);

    KernelFixtureAgent::fake(['Never sent.'])->preventStrayPrompts();

    expect(fn (): mixed => new KernelFixtureAgent($user, $organization)->prompt('Say hello.'))
        ->toThrow(AiPlatformDisabledException::class, 'AI is turned off for the platform');

    resolve(OrganizationContext::class)->set($organization);

    $log = AiAuditLog::query()->sole();

    expect($log->status)->toBe(AiAuditStatus::Blocked)
        ->and($log->blocked_reason)->toBe('AI is turned off for the platform.');

    $this->assertDatabaseCount('ai_credit_reservations', 0);
});

it('answers a killed platform with 503, not a quota 429', function (): void {
    $response = new AiPlatformDisabledException('AI is turned off for the platform.')->render(request());

    expect($response->getStatusCode())->toBe(503)
        ->and($response->getData(true))->toBe([
            'error' => 'ai_platform_disabled',
            'message' => 'AI is turned off for the platform.',
        ]);
});

it('lets runs through again once the switch is off', function (): void {
    [$user, $organization] = killSwitchMember();

    $settings = resolve(PlatformSettings::class);
    $settings->set(PlatformSettingKey::AiKillSwitch, true);
    $settings->set(PlatformSettingKey::AiKillSwitch, false);

    KernelFixtureAgent::fake(['Back.'])->preventStrayPrompts();

    expect(new KernelFixtureAgent($user, $organization)->prompt('Say hello.')->text)->toBe('Back.');
});

it('reports the switch through AiAvailability', function (): void {
    expect(AiAvailability::killed())->toBeFalse();

    resolve(PlatformSettings::class)->set(PlatformSettingKey::AiKillSwitch, true);

    expect(AiAvailability::killed())->toBeTrue();
});

it('hides the assistant from the shared props while the switch is on', function (): void {
    config()->set('features.defaults.ai-assist-enabled', true);

    $organization = Organization::factory()->create();
    $admin = User::factory()->superAdmin()->forOrganization($organization)->create();

    $this->actingAs($admin)->get(route('admin.announcements.create'))
        ->assertInertia(fn ($page) => $page->where('aiAssist', true));

    resolve(PlatformSettings::class)->set(PlatformSettingKey::AiKillSwitch, true);

    $this->actingAs($admin)->get(route('admin.announcements.create'))
        ->assertInertia(fn ($page) => $page->where('aiAssist', false));
});

it('refuses MCP calls while the switch is on', function (): void {
    [$user] = killSwitchMember();

    resolve(PlatformSettings::class)->set(PlatformSettingKey::AiKillSwitch, true);

    $response = StarterAiServer::actingAs($user)->tool(ListRecords::class, ['resource' => 'users']);

    $response->assertHasErrors();
});
