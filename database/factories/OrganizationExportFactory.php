<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\OrganizationExportStatus;
use App\Models\Organization;
use App\Models\OrganizationExport;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OrganizationExport>
 */
final class OrganizationExportFactory extends Factory
{
    protected $model = OrganizationExport::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'requested_by_id' => null,
            'status' => OrganizationExportStatus::Pending,
            'disk' => 'local',
        ];
    }

    public function building(): self
    {
        return $this->state(['status' => OrganizationExportStatus::Building]);
    }

    public function ready(): self
    {
        return $this->state(fn (): array => [
            'status' => OrganizationExportStatus::Ready,
            'path' => 'organization-exports/'.fake()->uuid().'.zip',
            'size_bytes' => 1024,
            'checksum_sha256' => hash('sha256', fake()->uuid()),
            'completed_at' => now(),
            'expires_at' => now()->addDays(7),
        ]);
    }

    public function expired(): self
    {
        return $this->ready()->state(['expires_at' => now()->subHour()]);
    }

    public function failed(): self
    {
        return $this->state([
            'status' => OrganizationExportStatus::Failed,
            'failure_reason' => 'organization_export.failed',
        ]);
    }
}
