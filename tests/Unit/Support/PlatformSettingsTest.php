<?php

declare(strict_types=1);

use App\Enums\PlatformSettingKey;
use App\Enums\SignupMode;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Support\PlatformSettings;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

it('reads the config default while no row exists', function (): void {
    $settings = resolve(PlatformSettings::class);

    expect($settings->signupMode())->toBe(SignupMode::Open)
        ->and($settings->aiKillSwitch())->toBeFalse();
});

it('reads a stored value and caches it under the fixed key', function (): void {
    PlatformSetting::factory()->create(['key' => PlatformSettingKey::SignupMode, 'value' => 'waitlist']);

    expect(resolve(PlatformSettings::class)->signupMode())->toBe(SignupMode::Waitlist)
        ->and(Cache::get('platform-setting:signup_mode'))->toBe('waitlist');

    DB::table('platform_settings')->update(['value' => json_encode('invite_only')]);

    expect(resolve(PlatformSettings::class)->signupMode())->toBe(SignupMode::Waitlist);
});

it('forgets the cache and records the actor on a write', function (): void {
    $settings = resolve(PlatformSettings::class);
    $admin = User::factory()->superAdmin()->create();

    expect($settings->aiKillSwitch())->toBeFalse();

    $settings->set(PlatformSettingKey::AiKillSwitch, true, $admin);

    expect($settings->aiKillSwitch())->toBeTrue()
        ->and(PlatformSetting::query()->sole()->updated_by_id)->toBe($admin->id);

    $settings->set(PlatformSettingKey::AiKillSwitch, false);

    expect($settings->aiKillSwitch())->toBeFalse()
        ->and(PlatformSetting::query()->sole()->updated_by_id)->toBeNull();
});

it('refuses a value of the wrong type for the key', function (mixed $key, mixed $value): void {
    resolve(PlatformSettings::class)->set($key, $value);
})->with([
    'unknown mode' => [PlatformSettingKey::SignupMode, 'closed'],
    'boolean mode' => [PlatformSettingKey::SignupMode, true],
    'string switch' => [PlatformSettingKey::AiKillSwitch, 'yes'],
])->throws(InvalidArgumentException::class);

it('falls back to the default when a stored mode is not a known one', function (): void {
    PlatformSetting::factory()->create(['key' => PlatformSettingKey::SignupMode, 'value' => 'bogus']);

    expect(resolve(PlatformSettings::class)->signupMode())->toBe(SignupMode::Open);
});

it('falls back to the default when the stored mode is not a string', function (): void {
    PlatformSetting::factory()->create(['key' => PlatformSettingKey::SignupMode, 'value' => 5]);

    expect(resolve(PlatformSettings::class)->signupMode())->toBe(SignupMode::Open);
});

it('falls back to the config default when the database cannot be read', function (): void {
    Cache::flush();

    $connection = DB::connection();
    $connection->beforeExecuting(function (string $query) use ($connection): void {
        if (str_contains($query, 'platform_settings')) {
            throw new QueryException($connection->getName(), $query, [], new RuntimeException('down'));
        }
    });

    $settings = resolve(PlatformSettings::class);

    expect($settings->signupMode())->toBe(SignupMode::Open)
        ->and($settings->aiKillSwitch())->toBeFalse();
});

it('names the admin who last changed a setting', function (): void {
    $admin = User::factory()->superAdmin()->create();

    resolve(PlatformSettings::class)->set(PlatformSettingKey::AiKillSwitch, true, $admin);

    expect(PlatformSetting::query()->sole()->updatedBy->is($admin))->toBeTrue();
});
