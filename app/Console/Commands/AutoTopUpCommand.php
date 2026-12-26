<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\AiAutoTopUpStatus;
use App\Jobs\TopUpAiCredit;
use App\Models\AiAutoTopUp;
use App\Models\AiAutoTopUpSetting;
use App\Models\Organization;
use App\Support\RowSecurity;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Queues an automatic top-up run for every organization that has the setting on
 * or a charge still pending. Runs across every organization by design, and
 * never in the path of an AI call, so a slow Stripe call delays nobody.
 *
 * Known limit: an archived organization is skipped, so a charge left pending
 * when it was archived is settled by Stripe's webhook only. Upgrade path:
 * bind the job's organization with trashed rows included.
 */
#[Description('Queue the automatic AI credit top-up for every organization that needs one')]
#[Signature('billing:auto-top-up')]
final class AutoTopUpCommand extends Command
{
    private const int CHUNK = 100;

    public function handle(): int
    {
        if (! config()->boolean('billing.enabled') || ! config()->boolean('billing.auto_top_up.enabled')) {
            $this->components->info('Automatic AI credit top-up is not enabled; nothing to queue.');

            return self::SUCCESS;
        }

        $queued = 0;

        RowSecurity::bypass(function () use (&$queued): void {
            Organization::query()
                ->where(fn (Builder $query): Builder => $query
                    ->whereIn('id', AiAutoTopUpSetting::withoutOrganizationScope()->where('enabled', true)->select('organization_id'))
                    ->orWhereIn('id', AiAutoTopUp::withoutOrganizationScope()->where('status', AiAutoTopUpStatus::Pending)->select('organization_id')))
                ->chunkById(self::CHUNK, function (Collection $organizations) use (&$queued): void {
                    foreach ($organizations as $organization) {
                        dispatch(new TopUpAiCredit($organization->id));
                        $queued++;
                    }
                });
        });

        $this->components->info(sprintf('Queued %d automatic top-up run(s).', $queued));

        return self::SUCCESS;
    }
}
