<?php

declare(strict_types=1);

namespace App\Actions;

use App\Enums\WaitlistStatus;
use App\Models\Activity;
use App\Models\User;
use App\Models\WaitlistEntry;
use App\Notifications\WaitlistApproved;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Approve or reject a waitlist entry. Approval mails the person a signed link
 * to the register form; both decisions are audited with the admin as causer.
 * Repeating the current decision does nothing, so a double click sends one mail.
 */
final readonly class DecideWaitlistEntry
{
    public function handle(User $admin, WaitlistEntry $entry, WaitlistStatus $decision): void
    {
        if ($entry->status === $decision) {
            return;
        }

        DB::transaction(function () use ($admin, $entry, $decision): void {
            $entry->forceFill([
                'status' => $decision,
                'decided_by_id' => $admin->id,
                'decided_at' => now(),
            ])->save();

            Activity::query()->create([
                'organization_id' => null,
                'log_name' => 'admin',
                'description' => sprintf('%s waitlist entry', $decision->value),
                'event' => 'updated',
                'causer_type' => $admin->getMorphClass(),
                'causer_id' => $admin->id,
                'properties' => ['waitlist_entry_id' => $entry->id, 'status' => $decision->value],
            ]);
        });

        if ($decision === WaitlistStatus::Approved) {
            Notification::route('mail', $entry->email)->notify(new WaitlistApproved($entry->email));
        }
    }
}
