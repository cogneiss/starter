<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\AiAutoTopUpSetting;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AiAutoTopUpSetting>
 */
final class AiAutoTopUpSettingFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'enabled' => false,
            'pack' => 'small',
            'threshold_micros' => 5_000_000,
            'monthly_limit' => 3,
            'consented_by_id' => User::factory(),
            'consented_at' => now(),
            'terms_version' => '2026-12',
            'disabled_reason' => null,
        ];
    }
}
