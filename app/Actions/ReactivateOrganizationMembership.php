<?php

declare(strict_types=1);

namespace App\Actions;

use App\Contracts\SeatGuard;
use App\Enums\MembershipStatus;
use App\Jobs\RecountOrganizationSeats;
use App\Models\OrganizationMembership;
use Illuminate\Support\Facades\DB;

final readonly class ReactivateOrganizationMembership
{
    public function __construct(private SeatGuard $seats) {}

    public function handle(OrganizationMembership $membership): OrganizationMembership
    {
        $wasActive = $membership->status === MembershipStatus::Active;

        // One transaction, so the organization lock the seat guard takes is held until the status changes.
        DB::transaction(function () use ($membership, $wasActive): void {
            if (! $wasActive) {
                $this->seats->assertCanAdd($membership->organization);
            }

            $membership->forceFill([
                'status' => MembershipStatus::Active,
                'joined_at' => $membership->joined_at ?? now(),
            ])->save();
        });

        if (! $wasActive) {
            dispatch(new RecountOrganizationSeats($membership->organization_id));
        }

        return $membership;
    }
}
