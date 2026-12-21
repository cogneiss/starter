<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Organization;
use App\Models\Subscription;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Subscription>
 */
final class SubscriptionFactory extends Factory
{
    protected $model = Subscription::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'type' => 'default',
            'stripe_id' => 'sub_'.Str::random(24),
            'stripe_status' => 'active',
            'stripe_price' => null,
            'quantity' => null,
            'trial_ends_at' => null,
            'ends_at' => null,
        ];
    }

    public function withPrice(string $price): self
    {
        return $this->state(['stripe_price' => $price]);
    }

    public function canceled(): self
    {
        return $this->state(['stripe_status' => 'canceled', 'ends_at' => now()->subDay()]);
    }

    public function pastDue(): self
    {
        return $this->state(['stripe_status' => 'past_due']);
    }
}
