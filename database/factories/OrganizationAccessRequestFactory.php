<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\AccessRequestStatus;
use App\Models\Organization;
use App\Models\OrganizationAccessRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OrganizationAccessRequest>
 */
final class OrganizationAccessRequestFactory extends Factory
{
    protected $model = OrganizationAccessRequest::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'user_id' => User::factory(),
            'status' => AccessRequestStatus::Pending,
        ];
    }

    public function status(AccessRequestStatus $status): self
    {
        return $this->state(['status' => $status]);
    }
}
