<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\ApiIdempotencyKey;
use App\Models\ApiToken;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<ApiIdempotencyKey>
 */
final class ApiIdempotencyKeyFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'token_id' => fn (array $attributes) => ApiToken::factory()->create(['organization_id' => $attributes['organization_id']])->id,
            'key' => Str::uuid()->toString(),
            'request_hash' => hash('sha256', Str::random(16)),
            'response_status' => null,
            'response_body' => null,
            'expires_at' => now()->addDay(),
        ];
    }

    public function expired(): self
    {
        return $this->state(['expires_at' => now()->subMinute()]);
    }
}
