<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\SupportAccessGrant;
use App\Models\User;

final readonly class RevokeSupportAccess
{
    /**
     * Revocation is a stamp, not a delete: the row stays so members can see who
     * used the grant. Revoking a grant twice keeps the first stamp.
     */
    public function handle(SupportAccessGrant $grant, User $revoker): void
    {
        if ($grant->revoked_at !== null) {
            return;
        }

        $grant->forceFill([
            'revoked_at' => now(),
            'revoked_by_id' => $revoker->id,
        ])->save();
    }
}
