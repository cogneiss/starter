<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\AuditChain;
use App\Models\Organization;
use App\Support\AuditChain\Hasher;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AuditChain>
 */
final class AuditChainFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'chain_key' => '',
            'organization_id' => Organization::factory(),
            'head_hash' => Hasher::GENESIS,
            'anchor_hash' => Hasher::GENESIS,
        ];
    }

    public function configure(): static
    {
        return $this->afterMaking(function (AuditChain $chain): void {
            if ($chain->chain_key === '') {
                $chain->chain_key = AuditChain::keyFor($chain->organization_id);
            }
        });
    }

    public function platform(): self
    {
        return $this->state(['organization_id' => null]);
    }
}
