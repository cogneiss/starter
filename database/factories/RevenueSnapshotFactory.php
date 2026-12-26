<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\RevenueSnapshot;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RevenueSnapshot>
 */
final class RevenueSnapshotFactory extends Factory
{
    protected $model = RevenueSnapshot::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'captured_on' => today(),
            'currency' => 'USD',
            'mrr_micros' => 0,
            'paying_subscriptions' => 0,
        ];
    }
}
