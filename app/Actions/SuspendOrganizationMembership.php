<?php

declare(strict_types=1);

namespace App\Actions;

use App\Enums\MembershipStatus;
use App\Jobs\RecountOrganizationSeats;
use App\Models\OrganizationMembership;
use Illuminate\Support\Facades\DB;

final readonly class SuspendOrganizationMembership
{
    public function __construct(private AssertNotLastActiveOwner $owners) {}

    /**
     * Suspension keeps the row, so history and audit survive.
     */
    public function handle(OrganizationMembership $membership): OrganizationMembership
    {
        DB::transaction(function () use ($membership): void {
            $this->owners->handle($membership);

            $membership->forceFill(['status' => MembershipStatus::Suspended])->save();

            dispatch(new RecountOrganizationSeats($membership->organization_id));
        });

        return $membership;
    }
}
