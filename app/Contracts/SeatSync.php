<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Models\Organization;

/**
 * Brings the billed seat count in line with who is active. Called by
 * RecountOrganizationSeats, never inline from a request.
 */
interface SeatSync
{
    public function sync(Organization $organization): void;
}
