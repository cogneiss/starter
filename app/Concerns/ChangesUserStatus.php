<?php

declare(strict_types=1);

namespace App\Concerns;

use App\Enums\MembershipStatus;
use App\Jobs\RecountOrganizationSeats;
use App\Models\Activity;
use App\Models\OrganizationMembership;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Bus\PendingDispatch;

/**
 * The shared steps of switching an account off or on: lock the platform admins
 * and the target in one ordered query, check who is acting, then write the
 * audit entry and recount seats. Call it inside RowSecurity::bypass and one
 * transaction, so a second admin acting at once waits for the first.
 */
trait ChangesUserStatus
{
    /**
     * Lock every platform admin plus the target, ordered by id so two admins
     * acting at once take the locks in the same order. The soft-delete scope
     * stays on, so an account DeleteAccount anonymised is never found.
     *
     * @throws AuthorizationException
     * @throws ModelNotFoundException
     */
    private function lockTarget(User $admin, User $target): User
    {
        $locked = User::query()
            ->where('is_super_admin', true)
            ->orWhereKey($target->id)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $actor = $locked->firstWhere('id', $admin->id);

        throw_unless($actor instanceof User && $actor->is_active && $actor->is_super_admin, AuthorizationException::class);

        $found = $locked->firstWhere('id', $target->id);

        if (! $found instanceof User) {
            throw (new ModelNotFoundException)->setModel(User::class, [$target->id]);
        }

        return $found;
    }

    private function record(User $admin, User $target, bool $isActive): void
    {
        Activity::query()->create([
            'organization_id' => null,
            'log_name' => 'admin',
            'description' => sprintf('%s user %s', $isActive ? 'enabled' : 'disabled', $target->id),
            'event' => 'updated',
            'causer_type' => $admin->getMorphClass(),
            'causer_id' => $admin->id,
            'properties' => ['user_id' => $target->id, 'is_active' => $isActive],
        ]);

        $target->memberships()
            ->where('status', MembershipStatus::Active)
            ->get()
            ->map(fn (OrganizationMembership $membership): string => $membership->organization_id)
            ->unique()
            ->each(fn (string $organizationId): PendingDispatch => dispatch(new RecountOrganizationSeats($organizationId)));
    }
}
