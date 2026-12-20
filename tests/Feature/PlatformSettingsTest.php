<?php

declare(strict_types=1);

use App\Enums\PlatformSettingKey;
use App\Enums\SignupMode;
use App\Models\Activity;
use App\Models\Organization;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Support\PlatformSettings;

it('shows the settings form to a platform admin with the defaults', function (): void {
    $this->actingAs(User::factory()->superAdmin()->create())
        ->get(route('admin.settings.edit'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('admin/settings')
            ->where('settings.signup_mode', 'open')
            ->where('settings.ai_kill_switch', false));
});

it('saves both settings and audits each change with the old and new value', function (): void {
    $admin = User::factory()->superAdmin()->create();

    $this->actingAs($admin)
        ->patch(route('admin.settings.update'), ['signup_mode' => 'invite_only', 'ai_kill_switch' => true])
        ->assertRedirectToRoute('admin.settings.edit');

    $settings = resolve(PlatformSettings::class);

    expect($settings->signupMode())->toBe(SignupMode::InviteOnly)
        ->and($settings->aiKillSwitch())->toBeTrue();

    $audit = Activity::withoutOrganizationScope()->where('log_name', 'admin')->where('event', 'updated')->get()->keyBy(fn (Activity $row) => $row->properties['key']);

    expect($audit)->toHaveCount(2)
        ->and($audit['signup_mode']->causer_id)->toBe($admin->id)
        ->and($audit['signup_mode']->properties->only(['old', 'new'])->all())->toBe(['old' => 'open', 'new' => 'invite_only'])
        ->and($audit['ai_kill_switch']->properties->only(['old', 'new'])->all())->toBe(['old' => false, 'new' => true]);
});

it('writes no audit entry for an unchanged value', function (): void {
    PlatformSetting::factory()->create(['key' => PlatformSettingKey::SignupMode, 'value' => 'waitlist']);

    $this->actingAs(User::factory()->superAdmin()->create())
        ->patch(route('admin.settings.update'), ['signup_mode' => 'waitlist', 'ai_kill_switch' => false])
        ->assertRedirectToRoute('admin.settings.edit');

    expect(Activity::withoutOrganizationScope()->where('event', 'updated')->count())->toBe(0);
});

it('rejects an invalid signup mode with 422', function (): void {
    $this->actingAs(User::factory()->superAdmin()->create())
        ->patch(route('admin.settings.update'), ['signup_mode' => 'closed', 'ai_kill_switch' => false])
        ->assertSessionHasErrors('signup_mode');

    expect(PlatformSetting::query()->count())->toBe(0);
});

it('hides the form from a non-admin with a 404', function (): void {
    $this->actingAs(User::factory()->create());

    $this->get(route('admin.settings.edit'))->assertNotFound();
    $this->patch(route('admin.settings.update'), ['signup_mode' => 'open', 'ai_kill_switch' => false])->assertNotFound();
});

it('keeps the audit rows on the platform chain when the admin has a current organization', function (): void {
    $organization = Organization::factory()->create();
    $admin = User::factory()->superAdmin()->create(['current_organization_id' => $organization->id]);
    $organization->memberships()->create(['user_id' => $admin->id, 'status' => 'active', 'joined_at' => now()]);

    $this->actingAs($admin)
        ->patch(route('admin.settings.update'), ['signup_mode' => 'invite_only', 'ai_kill_switch' => true])
        ->assertRedirectToRoute('admin.settings.edit');

    expect(Activity::withoutOrganizationScope()->where('log_name', 'admin')->pluck('organization_id')->all())->toBe([null, null]);

    $this->artisan('audit:verify')->assertSuccessful();
});
