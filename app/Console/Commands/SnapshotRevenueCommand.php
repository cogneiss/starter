<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\CaptureRevenueSnapshot;
use App\Models\RevenueSnapshot;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Writes the day's platform revenue snapshot. Safe to run twice: a second run
 * on the same day writes nothing.
 */
#[Description("Capture today's platform revenue snapshot (MRR and its movement)")]
#[Signature('billing:snapshot-revenue')]
final class SnapshotRevenueCommand extends Command
{
    public function handle(CaptureRevenueSnapshot $capture): int
    {
        if (! config()->boolean('billing.enabled')) {
            $this->components->info('Billing is not enabled; nothing to capture.');

            return self::SUCCESS;
        }

        $snapshot = $capture->handle();

        $this->components->info($snapshot instanceof RevenueSnapshot
            ? sprintf('Captured MRR of %d micros over %d paying subscription(s).', $snapshot->mrr_micros, $snapshot->paying_subscriptions)
            : "No snapshot written: today's exists, or the first one waits until every paying subscription has a price.");

        return self::SUCCESS;
    }
}
