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
use Illuminate\Support\Facades\Cache;

/**
 * Queues an automatic top-up run for every organization that has the setting
 * on, a charge still pending or a stop its owners were not told about. Runs
 * across every organization by design, and never in the path of an AI call, so a
 * slow Stripe call delays nobody.
 *
 * While charging is switched off, and for an archived organization, only what is
 * already open is queued: the run then voids or settles it and charges nothing.
 */
#[Description('Queue the automatic AI credit top-up for every organization that needs one')]
#[Signature('billing:auto-top-up')]
final class AutoTopUpCommand extends Command
{
    private const int CHUNK = 100;

    public function handle(): int
    {
        $charging = config()->boolean('billing.enabled') && config()->boolean('billing.auto_top_up.enabled');

        if (! $charging) {
            $this->components->info('Automatic AI credit top-up is not enabled; only open charges are closed.');
        }

        $queued = 0;

        RowSecurity::bypass(function () use ($charging, &$queued): void {
            Organization::withTrashed()
                ->where(fn (Builder $query): Builder => $query
                    ->when($charging, fn (Builder $on): Builder => $on->where(fn (Builder $live): Builder => $live
                        ->whereNull('deleted_at')
                        ->whereIn('id', AiAutoTopUpSetting::withoutOrganizationScope()->where('enabled', true)->select('organization_id'))))
                    ->orWhereIn('id', $this->untold())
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

    /**
     * The organizations whose setting a run switched off lately while the notice
     * could not be sent.
     *
     * @return list<string>
     */
    private function untold(): array
    {
        $settings = AiAutoTopUpSetting::withoutOrganizationScope()
            ->with('organization')
            ->where('enabled', false)
            ->whereNotNull('disabled_reason')
            ->where('updated_at', '>', now()->subDays(AiAutoTopUpSetting::NOTICE_DAYS))
            ->get()
            ->filter(function (AiAutoTopUpSetting $setting): bool {
                $notice = $setting->stopNotice();

                return $notice !== null && $setting->organization instanceof Organization && Cache::missing($setting->organization->cacheKey($notice));
            })
            ->all();

        return array_values(array_map(fn (AiAutoTopUpSetting $setting): string => $setting->organization_id, $settings));
    }
}
