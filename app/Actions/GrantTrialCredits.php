<?php

declare(strict_types=1);

namespace App\Actions;

use App\Billing\Plan;
use App\Billing\PlanCatalog;
use App\Models\AiCreditLedgerEntry;
use App\Models\Organization;
use App\Support\OrganizationContext;
use Illuminate\Support\Facades\DB;

/**
 * Grant the AI credit of a free trial: the plan's `ai_credit_micros.trial`, or
 * the monthly amount prorated to the trial length, whatever the interval. An
 * organization gets one trial grant, ever: several Checkout sessions opened
 * before any completes each start a trialing subscription. The row's external
 * reference is the id of the subscription that was granted.
 */
final readonly class GrantTrialCredits
{
    public function __construct(private PlanCatalog $catalog, private GrantAiCredits $grant, private OrganizationContext $context) {}

    /**
     * @param  array<string, mixed>  $subscription
     */
    public function handle(Organization $organization, array $subscription): bool
    {
        $subscriptionId = $subscription['id'] ?? null;
        $price = data_get($subscription, 'items.data.0.price.id');

        if (($subscription['status'] ?? null) !== 'trialing' || ! is_string($subscriptionId) || $subscriptionId === '' || ! is_string($price)) {
            return false;
        }

        $plan = $this->catalog->forPrice($price);

        if (! $plan instanceof Plan) {
            return false;
        }

        $micros = $plan->trialCreditMicros ?? intdiv($plan->aiCreditMicros('monthly') * ($plan->trialDays ?? 0), 30);

        if ($micros <= 0) {
            return false;
        }

        // The row lock makes two webhooks take turns between the check and the insert.
        return DB::transaction(function () use ($organization, $micros, $plan, $subscriptionId): bool {
            Organization::withTrashed()->whereKey($organization->id)->lockForUpdate()->value('id');

            if ($this->context->runAs($organization, fn (): bool => AiCreditLedgerEntry::query()->where('reason', 'like', 'trial:%')->exists())) {
                return false;
            }

            $this->grant->handle($organization, $micros, "trial:{$plan->key}", null, $subscriptionId);

            return true;
        });
    }
}
