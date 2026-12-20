<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\PlatformSettingKey;
use App\Enums\SignupMode;
use App\Models\PlatformSetting;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PlatformSetting>
 */
final class PlatformSettingFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'key' => PlatformSettingKey::SignupMode,
            'value' => SignupMode::Open->value,
            'updated_by_id' => null,
        ];
    }
}
