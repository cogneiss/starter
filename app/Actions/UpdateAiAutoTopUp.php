<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Activity;
use App\Models\AiAutoTopUpSetting;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final readonly class UpdateAiAutoTopUp
{
    /**
     * Save the organization's automatic top-up choice under its row lock and
     * write one audit entry. Turning it on needs a Stripe customer and an
     * active subscription, records who agreed, when and to which terms, and
     * clears any earlier stop reason; turning it off keeps the values it had.
     *
     * @param  array{enabled: bool, pack?: string, threshold_micros?: int, monthly_limit?: int}  $input
     *
     * @throws ValidationException when turning on without a Stripe customer or an active subscription
     */
    public function handle(Organization $organization, User $actor, array $input): AiAutoTopUpSetting
    {
        return DB::transaction(function () use ($organization, $actor, $input): AiAutoTopUpSetting {
            $locked = Organization::query()->whereKey($organization->getKey())->lockForUpdate()->firstOrFail();

            if ($input['enabled'] && ! $locked->hasStripeId()) {
                throw ValidationException::withMessages(['enabled' => __('ui.billing.no_customer')]);
            }

            if ($input['enabled'] && ! $locked->hasActiveSubscription()) {
                throw ValidationException::withMessages(['enabled' => __('ui.billing.credits.auto.subscription_required')]);
            }

            $setting = AiAutoTopUpSetting::query()->firstOrNew([], [
                'organization_id' => $organization->id,
                'enabled' => false,
                'pack' => $input['pack'] ?? '',
                'threshold_micros' => $input['threshold_micros'] ?? 0,
                'monthly_limit' => $input['monthly_limit'] ?? 3,
            ]);

            $before = $this->snapshot($setting);

            $setting->enabled = $input['enabled'];

            if ($input['enabled']) {
                $setting->pack = $input['pack'] ?? $setting->pack;
                $setting->threshold_micros = $input['threshold_micros'] ?? $setting->threshold_micros;
                $setting->monthly_limit = $input['monthly_limit'] ?? $setting->monthly_limit;
                $setting->consented_by_id = $actor->id;
                $setting->consented_at = now();
                $setting->terms_version = config()->string('billing.auto_top_up.terms_version');
                $setting->disabled_reason = null;
            }

            $setting->save();

            Activity::query()->create([
                'organization_id' => $organization->id,
                'log_name' => 'audit',
                'description' => 'billing_auto_top_up_updated Organization',
                'subject_type' => $organization->getMorphClass(),
                'subject_id' => $organization->getKey(),
                'event' => 'billing_auto_top_up_updated',
                'causer_type' => $actor->getMorphClass(),
                'causer_id' => $actor->getKey(),
                'properties' => ['before' => $before, 'after' => $this->snapshot($setting)],
            ]);

            return $setting;
        });
    }

    /**
     * @return array{enabled: bool, pack: string|null, threshold_micros: int|null, monthly_limit: int|null, terms_version: string|null}
     */
    private function snapshot(AiAutoTopUpSetting $setting): array
    {
        return [
            'enabled' => $setting->exists && $setting->enabled,
            'pack' => $setting->exists ? $setting->pack : null,
            'threshold_micros' => $setting->exists ? $setting->threshold_micros : null,
            'monthly_limit' => $setting->exists ? $setting->monthly_limit : null,
            'terms_version' => $setting->terms_version,
        ];
    }
}
