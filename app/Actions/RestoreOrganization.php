<?php

declare(strict_types=1);

namespace App\Actions;

use App\Jobs\SyncOrganizationSubscription;
use App\Models\Organization;

final readonly class RestoreOrganization
{
    public function handle(Organization $organization): void
    {
        $organization->restore();

        if ($organization->billsThroughStripe()) {
            dispatch(new SyncOrganizationSubscription($organization->id, SyncOrganizationSubscription::RESUME));
        }
    }
}
