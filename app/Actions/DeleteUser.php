<?php

declare(strict_types=1);

namespace App\Actions;

use App\Jobs\RecountOrganizationSeats;
use App\Models\AiMemory;
use App\Models\OrganizationMembership;
use App\Models\User;
use App\Support\RowSecurity;
use Illuminate\Foundation\Bus\PendingDispatch;
use Illuminate\Support\Facades\DB;

final readonly class DeleteUser
{
    /**
     * Deleting the person deletes what the assistant remembered about them,
     * in every organization. The memory table is not organization-scoped by a
     * global scope, so the purge says so itself rather than inheriting whatever
     * organization happens to be bound to the request doing the deleting.
     */
    public function handle(User $user): void
    {
        RowSecurity::bypass(function () use ($user): void {
            DB::transaction(function () use ($user): void {
                $organizationIds = $user->memberships()->get()
                    ->map(fn (OrganizationMembership $membership): string => $membership->organization_id)
                    ->unique();

                AiMemory::query()->where('user_id', $user->id)->delete();

                // The cascade removes the memberships without model events, so their avatars go here.
                $user->memberships()->get()->each(fn (OrganizationMembership $membership) => $membership->purgeMedia());

                $user->forceDelete();

                $organizationIds->each(fn (string $organizationId): PendingDispatch => dispatch(new RecountOrganizationSeats($organizationId)));
            });
        });
    }
}
