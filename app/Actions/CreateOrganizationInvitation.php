<?php

declare(strict_types=1);

namespace App\Actions;

use App\Contracts\SeatGuard;
use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\User;
use App\Notifications\OrganizationInvitationNotification;
use App\Support\DisposableEmail;
use App\Support\OrganizationRoleRules;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final readonly class CreateOrganizationInvitation
{
    public function __construct(
        private ResendOrganizationInvitation $resend,
        private SeatGuard $seats,
        private OrganizationRoleRules $roles,
        private DisposableEmail $disposable,
    ) {}

    /**
     * Invite an email address to the organization. An email that already has a
     * pending invitation is re-sent rather than invited twice (an expired one takes a seat again), and one that is
     * already a member is refused. The inviter may only name a role they could
     * hand out themselves: one they hold every permission of.
     */
    public function handle(Organization $organization, User $invitedBy, string $email, string $role): OrganizationInvitation
    {
        $email = Str::lower($email);

        $this->roles->assertAssignable($organization, $invitedBy, $role);

        if ($this->disposable->isBlocked($email)) {
            throw ValidationException::withMessages([
                'email' => __('ui.email_blocking.refused'),
            ]);
        }

        if ($this->isMember($organization, $email)) {
            throw ValidationException::withMessages([
                'email' => __('That person is already a member of this organization.'),
            ]);
        }

        $pending = OrganizationInvitation::query()
            ->where('email', $email)
            ->whereNull('accepted_at')
            ->first();

        if ($pending instanceof OrganizationInvitation) {
            return $this->resendPending($organization, $pending);
        }

        $token = Str::random(40);

        // One transaction, so the organization lock the seat guard takes is held until the invitation exists.
        $invitation = DB::transaction(function () use ($organization, $invitedBy, $email, $role, $token): OrganizationInvitation {
            $this->seats->assertCanAdd($organization);

            return OrganizationInvitation::query()->create([
                'organization_id' => $organization->id,
                'email' => $email,
                'role' => $role,
                'token' => hash('sha256', $token),
                'invited_by_user_id' => $invitedBy->id,
                'expires_at' => now()->addDays(7),
            ]);
        });

        Notification::route('mail', $email)
            ->notify(new OrganizationInvitationNotification($invitation, $token));

        return $invitation;
    }

    /**
     * A live invitation already holds its seat. An expired one holds none, so
     * bringing it back takes a seat and is held to the limit like a new one.
     */
    private function resendPending(Organization $organization, OrganizationInvitation $pending): OrganizationInvitation
    {
        if ($pending->expires_at->isFuture()) {
            return $this->resend->handle($pending);
        }

        return DB::transaction(function () use ($organization, $pending): OrganizationInvitation {
            $this->seats->assertCanAdd($organization);

            return $this->resend->handle($pending);
        });
    }

    private function isMember(Organization $organization, string $email): bool
    {
        return $organization->users()->where('email', $email)->exists();
    }
}
