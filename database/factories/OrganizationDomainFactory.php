<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\DomainPurpose;
use App\Models\Organization;
use App\Models\OrganizationDomain;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<OrganizationDomain>
 */
final class OrganizationDomainFactory extends Factory
{
    protected $model = OrganizationDomain::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'domain' => Str::lower(fake()->unique()->domainName()),
            'purpose' => DomainPurpose::Email,
            'verification_token' => Str::lower(Str::random(40)),
            'created_by_id' => null,
        ];
    }

    public function verified(): self
    {
        return $this->state(fn (): array => ['verified_at' => now(), 'last_checked_at' => now()]);
    }

    public function host(): self
    {
        return $this->state(['purpose' => DomainPurpose::Host]);
    }
}
