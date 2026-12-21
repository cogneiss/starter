<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Contracts\SeatSync;
use App\Models\Organization;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Recounts one organization's seats after somebody joined, left, was suspended
 * or was deleted. Idempotent and unique per organization, so a bulk change that
 * dispatches it once per member collapses into one run.
 */
final class RecountOrganizationSeats implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $organizationId)
    {
        $this->afterCommit();
    }

    public function uniqueId(): string
    {
        return $this->organizationId;
    }

    public function handle(SeatSync $sync): void
    {
        // An archived organization is soft-deleted and still has seats to settle;
        // a purged one is gone and has nothing left to count.
        $organization = Organization::withTrashed()->find($this->organizationId);

        if ($organization instanceof Organization) {
            $sync->sync($organization);
        }
    }
}
