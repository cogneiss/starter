<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Organization;
use App\Models\UsageReport;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<UsageReport>
 */
final class UsageReportFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $start = now()->subHours(2)->startOfHour();

        return [
            'organization_id' => Organization::factory(),
            'meter' => 'api_requests',
            'window_start' => $start,
            'window_end' => $start->copy()->addHour(),
            'quantity' => 10,
            'attempted_at' => null,
            'reported_at' => null,
            'abandoned_at' => null,
        ];
    }
}
