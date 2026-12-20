<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\OrganizationExportStatus;
use App\Models\OrganizationExport;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;

/**
 * Expires organization exports past their window, deleting the zip with the
 * row's claim on it. Runs across every organization by design: expiry is a
 * housekeeping fact, not a tenant's decision.
 */
#[Description('Expire organization data exports past their download window and delete their files')]
#[Signature('organizations:prune-exports')]
final class PruneOrganizationExportsCommand extends Command
{
    private const int CHUNK = 200;

    public function handle(): int
    {
        $expired = 0;

        OrganizationExport::withoutOrganizationScope()
            ->where('status', OrganizationExportStatus::Ready)
            ->where('expires_at', '<=', now())
            ->chunkById(self::CHUNK, function (Collection $exports) use (&$expired): void {
                foreach ($exports as $export) {
                    $export->expire();
                    $expired++;
                }
            });

        $this->components->info(sprintf('Expired %d organization export(s).', $expired));

        return self::SUCCESS;
    }
}
