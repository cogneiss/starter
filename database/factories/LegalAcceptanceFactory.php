<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\LegalDocument;
use App\Models\LegalAcceptance;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LegalAcceptance>
 */
final class LegalAcceptanceFactory extends Factory
{
    protected $model = LegalAcceptance::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'document' => LegalDocument::Terms,
            'version' => '2026-12-26',
            'accepted_at' => now(),
        ];
    }
}
