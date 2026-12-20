<?php

declare(strict_types=1);

namespace App\Actions;

use App\Enums\MembershipStatus;
use App\Models\OrganizationMembership;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final readonly class LeaveOrganization
{
    public function __construct(private RemoveOrganizationMembership $remove) {}

    /**
     * Remove the member's own membership, then point them at another
     * organization they actively belong to, or at none. A personal organization
     * cannot be left, and the last active owner is refused by the removal guard.
     *
     * @throws ValidationException
     */
    public function handle(OrganizationMembership $membership): void
    {
        if ($membership->organization->personal) {
            throw ValidationException::withMessages([
                'membership' => __('A personal organization cannot be left.'),
            ]);
        }

        DB::transaction(function () use ($membership): void {
            $this->remove->handle($membership);

            $user = $membership->user;
            $user->forceFill(['current_organization_id' => $this->nextOrganizationId($user)])->save();
        });
    }

    private function nextOrganizationId(User $user): ?string
    {
        $next = $user->memberships()
            ->where('status', MembershipStatus::Active)
            ->oldest('joined_at')
            ->first();

        return $next?->organization_id;
    }
}
