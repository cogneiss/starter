<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Contracts\PurgesOrganizationFiles;
use App\Models\Organization;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use InvalidArgumentException;

/**
 * Force-deletes organizations archived longer than the retention window.
 *
 * The files go first, through the registered purgers, because the rows that
 * name them vanish with the cascade. This runs across every organization by
 * design: the window is a platform rule, not a tenant's decision.
 */
#[Description('Permanently delete organizations archived past the retention window')]
#[Signature('organizations:purge-archived')]
final class PurgeArchivedOrganizationsCommand extends Command
{
    private const int CHUNK = 50;

    public function handle(): int
    {
        $purged = 0;

        Organization::onlyTrashed()
            ->where('deleted_at', '<=', now()->subDays(config()->integer('organizations.archive_retention_days')))
            ->chunkById(self::CHUNK, function (Collection $organizations) use (&$purged): void {
                foreach ($organizations as $organization) {
                    $this->purgeFiles($organization);
                    $organization->forceDelete();
                    $purged++;
                }
            });

        $this->components->info(sprintf('Purged %d archived organization(s).', $purged));

        return self::SUCCESS;
    }

    private function purgeFiles(Organization $organization): void
    {
        /** @var list<class-string<PurgesOrganizationFiles>> $purgers */
        $purgers = config()->array('organizations.file_purgers');

        foreach ($purgers as $purger) {
            $instance = resolve($purger);

            throw_unless($instance instanceof PurgesOrganizationFiles, InvalidArgumentException::class, "{$purger} must implement ".PurgesOrganizationFiles::class.'.');

            $instance->purge($organization);
        }
    }
}
