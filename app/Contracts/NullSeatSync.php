<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Models\Organization;

final readonly class NullSeatSync implements SeatSync
{
    public function sync(Organization $organization): void {}
}
