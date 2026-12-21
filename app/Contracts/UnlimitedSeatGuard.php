<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Models\Organization;

final readonly class UnlimitedSeatGuard implements SeatGuard
{
    public function assertCanAdd(Organization $organization, int $adding = 1): void {}

    public function usage(Organization $organization): null
    {
        return null;
    }
}
