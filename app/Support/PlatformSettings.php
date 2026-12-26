<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\PlatformSettingKey;
use App\Enums\SignupMode;
use App\Models\PlatformSetting;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Typed access to the platform-wide settings. A read hits the cache for
 * `cache_seconds` under `platform-setting:<key>`; a miss reads the row, and a
 * missing row or an unreachable database reads the config default, so a
 * database outage never turns a setting into an error. A write forgets the key.
 */
final class PlatformSettings
{
    public static function cacheKey(PlatformSettingKey $key): string
    {
        return 'platform-setting:'.$key->value;
    }

    public function signupMode(): SignupMode
    {
        $value = $this->get(PlatformSettingKey::SignupMode);

        return is_string($value)
            ? (SignupMode::tryFrom($value) ?? $this->defaultSignupMode())
            : $this->defaultSignupMode();
    }

    public function aiKillSwitch(): bool
    {
        return $this->get(PlatformSettingKey::AiKillSwitch) === true;
    }

    /**
     * The disposable domains and addresses an admin let through.
     *
     * @return list<string>
     */
    public function allowedEmailSenders(): array
    {
        $value = $this->get(PlatformSettingKey::AllowedEmailSenders);

        return is_string($value)
            ? array_values(array_filter(explode("\n", $value), static fn (string $line): bool => $line !== ''))
            : [];
    }

    /**
     * @throws InvalidArgumentException when the value is the wrong type for the key
     */
    public function set(PlatformSettingKey $key, bool|string $value, ?User $actor = null): void
    {
        $stored = $this->validated($key, $value);

        PlatformSetting::query()->updateOrCreate(
            ['key' => $key->value],
            ['value' => $stored, 'updated_by_id' => $actor?->id],
        );

        DB::afterCommit(fn (): bool => Cache::forget(self::cacheKey($key)));
    }

    private function get(PlatformSettingKey $key): bool|int|string|null
    {
        try {
            /** @var bool|int|string|null */
            return Cache::remember(
                self::cacheKey($key),
                now()->addSeconds(config()->integer('platform.cache_seconds')),
                function () use ($key): bool|int|string|null {
                    $row = PlatformSetting::query()->where('key', $key->value)->first();

                    return $row instanceof PlatformSetting ? $row->value : $this->default($key);
                },
            );
        } catch (QueryException) {
            return $this->default($key);
        }
    }

    private function default(PlatformSettingKey $key): bool|string
    {
        /** @var bool|string */
        return config('platform.defaults.'.$key->value);
    }

    private function defaultSignupMode(): SignupMode
    {
        return SignupMode::from(config()->string('platform.defaults.signup_mode'));
    }

    private function validated(PlatformSettingKey $key, bool|string $value): bool|string
    {
        return match ($key) {
            PlatformSettingKey::SignupMode => is_string($value) && SignupMode::tryFrom($value) instanceof SignupMode
                ? $value
                : throw new InvalidArgumentException('signup_mode takes open, invite_only or waitlist.'),
            PlatformSettingKey::AiKillSwitch => is_bool($value)
                ? $value
                : throw new InvalidArgumentException('ai_kill_switch takes true or false.'),
            PlatformSettingKey::AllowedEmailSenders => is_string($value)
                ? $value
                : throw new InvalidArgumentException('allowed_email_senders takes a string.'),
        };
    }
}
