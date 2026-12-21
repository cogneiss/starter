<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\OrganizationInvitation;
use Illuminate\Validation\ValidationException;

final readonly class UpdateOrganizationInvitationRole
{
    /**
     * Change the role a pending invitation will grant. An accepted invitation
     * has already granted its role, so changing it afterwards would be a lie.
     *
     * @throws ValidationException
     */
    public function handle(OrganizationInvitation $invitation, string $role): OrganizationInvitation
    {
        if ($invitation->accepted_at !== null) {
            throw ValidationException::withMessages([
                'role' => __('This invitation was already accepted.'),
            ]);
        }

        $invitation->update(['role' => $role]);

        return $invitation;
    }
}
