<?php

declare(strict_types=1);

namespace App\Actions;

use App\Enums\MembershipStatus;
use App\Jobs\RecountOrganizationSeats;
use App\Models\AiMemory;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\User;
use App\Support\RowSecurity;
use Illuminate\Foundation\Bus\PendingDispatch;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final readonly class DeleteUser
{
    public function __construct(private AssertNotLastActiveOwner $guard) {}

    /**
     * Deleting the person deletes what the assistant remembered about them,
     * in every organization. The memory table is not organization-scoped by a
     * global scope, so the purge says so itself rather than inheriting whatever
     * organization happens to be bound to the request doing the deleting.
     *
     * The last active platform admin and the last active owner of an
     * organization that has other members cannot delete themselves: both
     * guards run inside the transaction, under the same lock the admin actions
     * take.
     *
     * @throws ValidationException
     */
    public function handle(User $user): void
    {
        RowSecurity::bypass(function () use ($user): void {
            DB::transaction(function () use ($user): void {
                $this->assertNotLastPlatformAdmin($user);

                $user->memberships()
                    ->where('status', MembershipStatus::Active)
                    ->get()
                    ->each(fn (OrganizationMembership $membership) => $this->assertNobodyIsStranded($membership));

                $this->remove($user);
            });
        });
    }

    /**
     * Remove an account the system has already decided to remove: the
     * retention purge of an anonymised account and the demo reset. Neither
     * guard runs, because nobody is choosing to leave. The purged account can
     * no longer sign in, and the reset deletes its organizations as well.
     */
    public function purge(User $user): void
    {
        RowSecurity::bypass(function () use ($user): void {
            DB::transaction(function () use ($user): void {
                $this->remove($user);
            });
        });
    }

    private function remove(User $user): void
    {
        $organizationIds = $user->memberships()->get()
            ->map(fn (OrganizationMembership $membership): string => $membership->organization_id)
            ->unique();

        AiMemory::query()->where('user_id', $user->id)->delete();

        // The cascade removes the memberships without model events, so their avatars go here.
        $user->memberships()->get()->each(fn (OrganizationMembership $membership) => $membership->purgeMedia());

        $user->forceDelete();

        $organizationIds->each(fn (string $organizationId): PendingDispatch => dispatch(new RecountOrganizationSeats($organizationId)));
    }

    /**
     * An organization the person is alone in, their personal one included,
     * leaves nobody behind without an owner, so it does not hold them back.
     * Its open invitations go with them, or an invitee could later join an
     * organization nobody owns. The row is locked first, as the guard does, so
     * a member added a moment earlier is counted.
     *
     * Known limit: an invitation being accepted in another transaction at the
     * same moment is not seen, because accepting takes no lock on the
     * organization. Closing that means locking the row in
     * AcceptOrganizationInvitation as well.
     */
    private function assertNobodyIsStranded(OrganizationMembership $membership): void
    {
        Organization::query()->withTrashed()->whereKey($membership->organization_id)->lockForUpdate()->first();

        if ($this->hasOtherMembers($membership)) {
            $this->guard->handle($membership);

            return;
        }

        DB::table('organization_invitations')
            ->where('organization_id', $membership->organization_id)
            ->whereNull('accepted_at')
            ->delete();
    }

    private function hasOtherMembers(OrganizationMembership $membership): bool
    {
        return OrganizationMembership::query()
            ->where('organization_id', $membership->organization_id)
            ->where('user_id', '!=', $membership->user_id)
            ->exists();
    }

    private function assertNotLastPlatformAdmin(User $user): void
    {
        $locked = User::query()
            ->where('is_super_admin', true)
            ->orWhereKey($user->id)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $others = $locked->filter(fn (User $admin): bool => $admin->is_super_admin && $admin->is_active && ! $admin->is($user));

        if ($user->is_super_admin && $user->is_active && $others->isEmpty()) {
            throw ValidationException::withMessages(['password' => __('ui.admin_users.error_last_admin')]);
        }
    }
}
