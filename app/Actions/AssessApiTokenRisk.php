<?php

declare(strict_types=1);

namespace App\Actions;

use App\Data\ApiTokenRiskData;
use App\Enums\ActivityRisk;
use App\Enums\KnownFeatures;
use App\Models\ApiRequestLog;
use App\Models\Organization;
use App\Support\RowSecurity;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Laravel\Pennant\Feature;
use stdClass;

/**
 * Rates each token from its last 24 hours of request log. Computed when read
 * and stored nowhere. Only tokens that are not ok come back, suspicious first.
 */
final readonly class AssessApiTokenRisk
{
    /**
     * @return list<ApiTokenRiskData>
     */
    public function handle(?Organization $organization = null): array
    {
        // The query spans organizations for the digest and is narrowed by hand
        // for the page, so the row-level policy is bypassed for the whole read.
        return RowSecurity::bypass(fn (): array => $this->assess($organization));
    }

    /**
     * @return list<ApiTokenRiskData>
     */
    private function assess(?Organization $organization): array
    {
        $tiers = [];
        $risks = [];

        foreach ($this->totals($organization) as $row) {
            $organizationId = is_string($row->organization_id) ? $row->organization_id : '';
            $tiers[$organizationId] ??= $this->perTokenLimit($organizationId);

            $reasons = $this->reasons($this->toInt($row->requests), $this->toInt($row->throttled), $this->toInt($row->refused), $tiers[$organizationId]);

            if ($reasons === []) {
                continue;
            }

            $risks[] = new ApiTokenRiskData(
                tokenName: is_string($row->token_name) ? $row->token_name : '',
                organizationName: is_string($row->organization_name) ? $row->organization_name : '',
                rating: count($reasons) >= 2 ? ActivityRisk::Suspicious : ActivityRisk::Watch,
                reasons: $reasons,
            );
        }

        usort($risks, fn (ApiTokenRiskData $a, ApiTokenRiskData $b): int => [$a->rating === ActivityRisk::Suspicious ? 0 : 1, $a->organizationName, $a->tokenName]
            <=> [$b->rating === ActivityRisk::Suspicious ? 0 : 1, $b->organizationName, $b->tokenName]);

        return $risks;
    }

    /**
     * @return list<string>
     */
    private function reasons(int $requests, int $throttled, int $refused, int $perTokenLimit): array
    {
        if ($requests < config()->integer('api.risk.min_requests')) {
            return [];
        }

        return array_values(array_filter([
            $throttled >= $requests * config()->float('api.risk.throttled') ? 'api_risk.reason.throttled' : null,
            $refused >= $requests * config()->float('api.risk.refused') ? 'api_risk.reason.refused' : null,
            $requests >= $perTokenLimit * 60 * 24 * config()->float('api.risk.sustained') ? 'api_risk.reason.sustained' : null,
        ]));
    }

    /**
     * Requests, throttled and refused counts per live token in the window. A
     * pruned token has no row to join, so its traffic is not rated.
     *
     * @return Collection<int, stdClass>
     */
    private function totals(?Organization $organization): Collection
    {
        return ApiRequestLog::withoutOrganizationScope()
            ->toBase()
            ->join('personal_access_tokens', 'personal_access_tokens.id', '=', 'api_request_logs.api_token_id')
            ->join('organizations', 'organizations.id', '=', 'api_request_logs.organization_id')
            ->whereNull('organizations.deleted_at')
            ->where('api_request_logs.created_at', '>=', now()->subDay())
            ->when($organization instanceof Organization, fn (Builder $query): Builder => $query->where('api_request_logs.organization_id', $organization?->id))
            ->groupBy('api_request_logs.api_token_id', 'api_request_logs.organization_id', 'personal_access_tokens.name', 'organizations.name')
            ->selectRaw('api_request_logs.organization_id as organization_id')
            ->selectRaw('personal_access_tokens.name as token_name')
            ->selectRaw('organizations.name as organization_name')
            ->selectRaw('count(*) as requests')
            ->selectRaw('coalesce(sum(case when api_request_logs.status = 429 then 1 else 0 end), 0) as throttled')
            ->selectRaw('coalesce(sum(case when api_request_logs.status in (403, 404) then 1 else 0 end), 0) as refused')
            ->get();
    }

    /**
     * The organization's tier cap per token per minute, falling back to the
     * default tier for a name config does not know.
     */
    private function perTokenLimit(string $organizationId): int
    {
        $tier = Feature::for(Organization::query()->findOrFail($organizationId))->value(KnownFeatures::API_RATE_TIER);
        $tiers = config()->array('api.rate_tiers.tiers');

        if (! is_string($tier) || ! array_key_exists($tier, $tiers)) {
            $tier = config()->string('api.rate_tiers.default');
        }

        $limit = is_array($tiers[$tier]) ? $tiers[$tier]['per_token'] : 0;

        return is_int($limit) ? $limit : 0;
    }

    private function toInt(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }
}
