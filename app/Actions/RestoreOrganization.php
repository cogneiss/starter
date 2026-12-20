<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Organization;

final readonly class RestoreOrganization
{
    public function handle(Organization $organization): void
    {
        $organization->restore();
    }
}
