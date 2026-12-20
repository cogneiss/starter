<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\AiReservationStatus;
use App\Models\AiCreditReservation;
use App\Support\RowSecurity;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Description('Release AI budget reservations held past their expiry')]
#[Signature('ai:release-stale-reservations')]
final class ReleaseStaleAiReservationsCommand extends Command
{
    /**
     * A run that died without settling leaves its hold behind. Across every
     * organization, a hold past its expiry stops counting against the budget.
     */
    public function handle(): int
    {
        // Console run with nothing bound: the policy is bypassed for the sweep.
        $released = RowSecurity::bypass(fn (): int => AiCreditReservation::withoutOrganizationScope()
            ->where('status', AiReservationStatus::Held)
            ->where('expires_at', '<=', now())
            ->update(['status' => AiReservationStatus::Released, 'updated_at' => now()]));

        $this->components->info(sprintf('Released %d stale AI reservations.', $released));

        return self::SUCCESS;
    }
}
