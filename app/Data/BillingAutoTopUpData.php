<?php

declare(strict_types=1);

namespace App\Data;

use App\Billing\CreditPackCatalog;
use App\Models\AiAutoTopUp;
use App\Models\AiAutoTopUpSetting;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * The automatic top-up choice of the bound organization, with the values the
 * form offers and why it stopped, if it did. Without a saved choice it holds
 * the defaults: off, the first pack for sale, the lowest threshold, 3 a month.
 */
#[TypeScript('BillingAutoTopUp')]
final class BillingAutoTopUpData extends Data
{
    /**
     * @param  list<int>  $thresholds
     */
    public function __construct(
        public bool $enabled,
        public string $pack,
        public int $thresholdMicros,
        public int $monthlyLimit,
        public int $usedThisMonth,
        public ?string $stoppedReason,
        public array $thresholds,
        public int $maxPerMonth,
    ) {}

    /**
     * Null while the platform switch is off or no pack is for sale. Reads the
     * organization bound to the current context.
     */
    public static function current(): ?self
    {
        $packs = array_keys(resolve(CreditPackCatalog::class)->all());

        if (! config()->boolean('billing.auto_top_up.enabled') || $packs === []) {
            return null;
        }

        $thresholds = array_values(array_filter(config()->array('billing.auto_top_up.thresholds_micros'), is_int(...)));
        sort($thresholds);
        $max = config()->integer('billing.auto_top_up.max_per_month');
        $setting = AiAutoTopUpSetting::query()->first();

        return new self(
            enabled: $setting instanceof AiAutoTopUpSetting && $setting->enabled,
            pack: $setting instanceof AiAutoTopUpSetting ? $setting->pack : $packs[0],
            thresholdMicros: $setting instanceof AiAutoTopUpSetting ? $setting->threshold_micros : $thresholds[0] ?? 0,
            monthlyLimit: $setting instanceof AiAutoTopUpSetting ? $setting->monthly_limit : min(3, $max),
            usedThisMonth: AiAutoTopUp::query()->where('created_at', '>=', now()->utc()->startOfMonth())->count(),
            stoppedReason: $setting instanceof AiAutoTopUpSetting && ! $setting->enabled ? $setting->disabled_reason?->value : null,
            thresholds: $thresholds,
            maxPerMonth: $max,
        );
    }
}
