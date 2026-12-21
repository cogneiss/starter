<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Contracts\SeatSync;
use App\Models\Organization;
use App\Models\Subscription;
use App\Support\RowSecurity;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Throwable;

/**
 * Brings every subscribed organization's billed quantity in line with its
 * active members, so a recount job that never ran heals within a day. Runs
 * across every organization by design: it is the platform's reconcile.
 */
#[Description('Reconcile the billed seat quantity of every subscribed organization')]
#[Signature('billing:sync-seats')]
final class SyncSeatsCommand extends Command
{
    private const int CHUNK = 100;

    public function handle(SeatSync $sync): int
    {
        if (! config()->boolean('billing.enabled')) {
            $this->components->info('Billing is not enabled; nothing to sync.');

            return self::SUCCESS;
        }

        $checked = 0;
        $failed = 0;

        RowSecurity::bypass(function () use ($sync, &$checked, &$failed): void {
            Organization::query()
                ->whereIn('id', Subscription::withoutOrganizationScope()->select('organization_id'))
                ->chunkById(self::CHUNK, function (Collection $organizations) use ($sync, &$checked, &$failed): void {
                    foreach ($organizations as $organization) {
                        $checked++;

                        try {
                            $sync->sync($organization);
                        } catch (Throwable $exception) {
                            // One organization's Stripe error must not stop the others; tomorrow's run retries it.
                            report($exception);
                            $failed++;
                        }
                    }
                });
        });

        $this->components->info(sprintf('Checked %d organization(s); %d failed.', $checked, $failed));

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
