<?php

declare(strict_types=1);

namespace App\Actions;

use App\Enums\PlatformSettingKey;
use App\Enums\SignupMode;
use App\Models\Activity;
use App\Models\User;
use App\Support\PlatformSettings;
use Illuminate\Support\Facades\DB;

/**
 * Change the platform settings an admin edits on one form. Each value that
 * differs from what is stored gets one audit entry naming the old and the new
 * value, with the admin as causer; an unchanged value writes nothing.
 */
final readonly class UpdatePlatformSettings
{
    public function __construct(private PlatformSettings $settings) {}

    public function handle(User $admin, SignupMode $signupMode, bool $aiKillSwitch, string $allowedEmailSenders): void
    {
        DB::transaction(function () use ($admin, $signupMode, $aiKillSwitch, $allowedEmailSenders): void {
            $this->change($admin, PlatformSettingKey::SignupMode, $this->settings->signupMode()->value, $signupMode->value);
            $this->change($admin, PlatformSettingKey::AiKillSwitch, $this->settings->aiKillSwitch(), $aiKillSwitch);
            $this->change($admin, PlatformSettingKey::AllowedEmailSenders, implode("\n", $this->settings->allowedEmailSenders()), $allowedEmailSenders);
        });
    }

    private function change(User $admin, PlatformSettingKey $key, bool|string $old, bool|string $new): void
    {
        if ($old === $new) {
            return;
        }

        $this->settings->set($key, $new, $admin);

        Activity::query()->create([
            'organization_id' => null,
            'log_name' => 'admin',
            'description' => sprintf('changed platform setting %s', $key->value),
            'event' => 'updated',
            'causer_type' => $admin->getMorphClass(),
            'causer_id' => $admin->id,
            'properties' => ['key' => $key->value, 'old' => $old, 'new' => $new],
        ]);
    }
}
