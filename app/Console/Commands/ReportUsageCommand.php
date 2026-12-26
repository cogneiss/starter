<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\ReportOrganizationUsage;
use App\Models\Organization;
use App\Models\Subscription;
use App\Support\RowSecurity;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Throwable;

/**
 * Reports every subscribed organization's metered usage to Stripe. Runs across
 * every organization by design, archived ones included: they pay until their
 * period ends. Fails the run when an organization errors or a report was given
 * up on, so the scheduler's failure is visible.
 */
#[Description('Report the metered usage of every subscribed organization to Stripe')]
#[Signature('billing:report-usage')]
final class ReportUsageCommand extends Command
{
    private const int CHUNK = 100;

    public function handle(ReportOrganizationUsage $usage): int
    {
        if (! config()->boolean('billing.enabled')) {
            $this->components->info('Billing is not enabled; no usage to report.');

            return self::SUCCESS;
        }

        $checked = 0;
        $failed = 0;

        RowSecurity::bypass(function () use ($usage, &$checked, &$failed): void {
            Organization::query()
                ->withTrashed()
                ->whereIn('id', Subscription::withoutOrganizationScope()->select('organization_id'))
                ->chunkById(self::CHUNK, function (Collection $organizations) use ($usage, &$checked, &$failed): void {
                    foreach ($organizations as $organization) {
                        $checked++;

                        try {
                            $failed += $usage->handle($organization) ? 0 : 1;
                        } catch (Throwable $exception) {
                            // One organization's Stripe error must not stop the others; the next hour retries it.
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
