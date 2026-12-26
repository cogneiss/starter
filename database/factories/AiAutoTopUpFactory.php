<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\AiAutoTopUpStatus;
use App\Models\AiAutoTopUp;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AiAutoTopUp>
 */
final class AiAutoTopUpFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'pack' => 'small',
            'credit_micros' => 10_000_000,
            'status' => AiAutoTopUpStatus::Pending,
            'stripe_invoice_id' => null,
            'failure_reason' => null,
            'attempted_at' => null,
            'settled_at' => null,
        ];
    }
}
