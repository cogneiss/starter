<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\AiAutoTopUpSetting;
use App\Models\Organization;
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
            'consented_by_id' => null,
            'consented_at' => null,
            'terms_version' => null,
            'disabled_reason' => null,
        ];
    }
}
