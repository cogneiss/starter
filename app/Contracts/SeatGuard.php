<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Data\SeatUsageData;
use App\Models\Organization;
use Illuminate\Validation\ValidationException;

/**
 * Decides whether an organization has room for more members. Every join path
 * asks it once, through AddOrganizationMember, before a membership row exists.
 */
interface SeatGuard
{
    /**
     * @param  int  $adding  how many seats the caller is about to take
     *
     * @throws ValidationException when the organization is full
     */
    public function assertCanAdd(Organization $organization, int $adding = 1): void;

    /**
     * Seats used against the limit, for screens that show it. Null when the
     * organization has no seat limit.
     */
    public function usage(Organization $organization): ?SeatUsageData;
}
