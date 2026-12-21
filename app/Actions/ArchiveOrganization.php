<?php

declare(strict_types=1);

namespace App\Actions;

use App\Enums\MembershipStatus;
use App\Jobs\RecountOrganizationSeats;
use App\Jobs\SyncOrganizationSubscription;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final readonly class ArchiveOrganization
{
    /**
     * Soft-delete the organization and move everyone who was working in it to
     * another active membership, or to none.
     *
     * @throws ValidationException
     */
    public function handle(Organization $organization): void
    {
        if ($organization->personal) {
            throw ValidationException::withMessages([
                'organization' => __('A personal organization cannot be archived.'),
            ]);
        }

        DB::transaction(function () use ($organization): void {
            User::query()
                ->where('current_organization_id', $organization->id)
                ->each(function (User $user) use ($organization): void {
                    $next = $user->organizations()
                        ->wherePivot('status', MembershipStatus::Active->value)
                        ->whereKeyNot($organization->id)
                        ->orderBy('name')
                        ->first();

                    $user->forceFill(['current_organization_id' => $next?->id])->save();
                });

            $organization->delete();
        });

        dispatch(new RecountOrganizationSeats($organization->id));

        if ($organization->billsThroughStripe()) {
            dispatch(new SyncOrganizationSubscription($organization->id, SyncOrganizationSubscription::CANCEL_AT_PERIOD_END));
        }
    }
}
