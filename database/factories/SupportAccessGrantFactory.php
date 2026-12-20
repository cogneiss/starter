<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Organization;
use App\Models\SupportAccessGrant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SupportAccessGrant>
 */
final class SupportAccessGrantFactory extends Factory
{
    protected $model = SupportAccessGrant::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'granted_by_id' => null,
            'note' => null,
            'expires_at' => now()->addHours(24),
            'revoked_at' => null,
            'revoked_by_id' => null,
        ];
    }

    public function expired(): self
    {
        return $this->state(['expires_at' => now()->subMinute()]);
    }

    public function revoked(): self
    {
        return $this->state(['revoked_at' => now()]);
    }
}
