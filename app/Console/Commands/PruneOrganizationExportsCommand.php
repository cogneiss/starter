<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\OrganizationExportStatus;
use App\Models\OrganizationExport;
use App\Support\RowSecurity;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;

/**
 * Expires organization exports past their window, deleting the zip with the
 * row's claim on it, and fails exports stuck in pending or building. Runs across every organization by design: expiry is a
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
        $failed = 0;

        RowSecurity::bypass(function () use (&$expired, &$failed): void {
            OrganizationExport::withoutOrganizationScope()
                ->where('status', OrganizationExportStatus::Ready)
                ->where('expires_at', '<=', now())
                ->chunkById(self::CHUNK, function (Collection $exports) use (&$expired): void {
                    foreach ($exports as $export) {
                        $export->expire();
                        $expired++;
                    }
                });

            // A worker that died mid-build never reached the job's own failure
            // handling; nothing else would move the row out of pending/building.
            $failed = OrganizationExport::withoutOrganizationScope()
                ->whereIn('status', [OrganizationExportStatus::Pending, OrganizationExportStatus::Building])
                ->where('updated_at', '<=', now()->subMinutes(config()->integer('organizations.export_stale_after_minutes')))
                ->update(['status' => OrganizationExportStatus::Failed, 'failure_reason' => 'organization_export.failed']);
        });

        $this->components->info(sprintf('Expired %d and failed %d stale organization export(s).', $expired, $failed));

        return self::SUCCESS;
    }
}
