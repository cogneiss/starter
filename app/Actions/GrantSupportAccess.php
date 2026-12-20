<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\SupportAccessGrant;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final readonly class GrantSupportAccess
{
    /**
     * Let platform staff impersonate this organization for a number of hours.
     * The organization comes from the bound context, never from the caller. An
     * organization has one active grant at a time, so granting again moves its
     * expiry instead of stacking a second one.
     */
    public function handle(User $granter, int $hours, ?string $note = null): SupportAccessGrant
    {
        return DB::transaction(function () use ($granter, $hours, $note): SupportAccessGrant {
            $grant = SupportAccessGrant::active()->lockForUpdate()->first();

            if ($grant instanceof SupportAccessGrant) {
                $grant->forceFill([
                    'expires_at' => now()->addHours($hours),
                    'note' => $note ?? $grant->note,
                ])->save();

                return $grant;
            }

            return SupportAccessGrant::query()->create([
                'granted_by_id' => $granter->id,
                'note' => $note,
                'expires_at' => now()->addHours($hours),
            ]);
        });
    }
}
