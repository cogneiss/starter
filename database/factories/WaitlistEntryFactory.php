<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\WaitlistStatus;
use App\Models\User;
use App\Models\WaitlistEntry;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WaitlistEntry>
 */
final class WaitlistEntryFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'email' => fake()->unique()->safeEmail(),
            'name' => fake()->name(),
            'status' => WaitlistStatus::Pending,
            'decided_by_id' => null,
            'decided_at' => null,
        ];
    }

    public function approved(): self
    {
        return $this->state(fn (): array => [
            'status' => WaitlistStatus::Approved,
            'decided_by_id' => User::factory(),
            'decided_at' => now(),
        ]);
    }

    public function rejected(): self
    {
        return $this->state(fn (): array => [
            'status' => WaitlistStatus::Rejected,
            'decided_by_id' => User::factory(),
            'decided_at' => now(),
        ]);
    }
}
