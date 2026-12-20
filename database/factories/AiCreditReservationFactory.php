<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\AiReservationStatus;
use App\Models\AiCreditReservation;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<AiCreditReservation>
 */
final class AiCreditReservationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'user_id' => null,
            'run_id' => (string) Str::uuid7(),
            'amount_micros' => 250_000,
            'status' => AiReservationStatus::Held,
            'expires_at' => now()->addMinutes(15),
            'settled_at' => null,
        ];
    }
}
