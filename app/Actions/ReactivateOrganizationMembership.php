<?php

declare(strict_types=1);

namespace App\Actions;

use App\Contracts\SeatGuard;
use App\Enums\MembershipStatus;
use App\Jobs\RecountOrganizationSeats;
use App\Models\OrganizationMembership;

final readonly class ReactivateOrganizationMembership
{
    public function __construct(private SeatGuard $seats) {}

    public function handle(OrganizationMembership $membership): OrganizationMembership
    {
        $wasActive = $membership->status === MembershipStatus::Active;

        if (! $wasActive) {
            $this->seats->assertCanAdd($membership->organization);
        }

        $membership->forceFill([
            'status' => MembershipStatus::Active,
            'joined_at' => $membership->joined_at ?? now(),
        ])->save();

        if (! $wasActive) {
            dispatch(new RecountOrganizationSeats($membership->organization_id));
        }

        return $membership;
    }
}
