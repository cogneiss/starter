<?php

declare(strict_types=1);

namespace App\Enums;

use App\Billing\CurrentPlan;
use App\Models\FeatureOverride;
use App\Models\Organization;
use Illuminate\Contracts\Database\Query\Builder;

/**
 * Every feature flag the application knows about. A flag that is not a case
 * here resolves to false forever, so KnownFeaturesTest fails the build when
 * code references a string that is not listed.
 */
enum KnownFeatures: string
{
    case AiAssistEnabled = 'ai-assist-enabled';
    case AiBriefingEnabled = 'ai-briefing-enabled';
    case CustomDomains = 'custom-domains';
    case CustomRoles = 'custom-roles';
    case DomainJoin = 'domain-join';
    case ImpersonationEnabled = 'impersonation-enabled';
    case MediaLibrary = 'media-library';
    case SocialLoginEnabled = 'social-login-enabled';
    case WriteApi = 'write-api';

    /**
     * The Pennant feature naming an organization's API rate tier. A
     * string-valued feature, not a boolean flag, so it is a constant rather
     * than a case; every reference goes through it, so a typo cannot exist.
     * Its default lives in config/api.php as `rate_tiers.default`.
     */
    public const string API_RATE_TIER = 'api-rate-tier';

    /**
     * The API rate tier: the plan's tier, else the default tier in config/api.php.
     */
    public static function rateTierFor(?Organization $organization): string
    {
        $tier = config()->string('api.rate_tiers.default');

        $planTier = resolve(CurrentPlan::class)->for($organization)->apiRateTier;
        if ($planTier !== null) {
            $tier = $planTier;
        }

        return $tier;
    }

    /**
     * A live override wins, then the organization's plan, then the configured default.
     */
    public function enabledFor(?Organization $organization): bool
    {
        if (! $organization instanceof Organization) {
            return $this->default();
        }

        $override = FeatureOverride::query()
            ->where('organization_id', $organization->id)
            ->where('feature', $this->value)
            ->where(fn (Builder $query): Builder => $query
                ->whereNull('expires_at')
                ->orWhere('expires_at', '>', now()))
            ->first();

        if ($override instanceof FeatureOverride) {
            return $override->value;
        }

        $enabled = $this->default();

        $planValue = resolve(CurrentPlan::class)->for($organization)->features[$this->value] ?? null;
        if ($planValue !== null) {
            $enabled = $planValue;
        }

        return $enabled;
    }

    public function default(): bool
    {
        return config()->boolean('features.defaults.'.$this->value);
    }
}
