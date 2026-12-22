<?php

declare(strict_types=1);

namespace App\Billing;

use App\Models\Organization;
use App\Models\Subscription;
use App\Support\OrganizationContext;

/**
 * Whether an organization may start a plan with its free trial: billing applies
 * to it, the plan has trial days, and it has never had a subscription. This is
 * eligibility, not plan resolution, which stays with CurrentPlan.
 *
 * Known limit: it is asked when the Checkout session is created, so two sessions
 * opened before either completes both carry the trial. The upgrade path is a
 * stored `trial_started_at` on the organization.
 */
final readonly class TrialEligibility
{
    public function __construct(private CurrentPlan $currentPlan, private OrganizationContext $context) {}

    public function for(Organization $organization, Plan $plan): bool
    {
        return $this->forPlans($organization, [$plan])[$plan->key];
    }

    /**
     * The same answer for several plans, asking about past subscriptions once.
     *
     * @param  array<array-key, Plan>  $plans
     * @return array<string, bool> keyed by plan key
     */
    public function forPlans(Organization $organization, array $plans): array
    {
        $billable = $this->currentPlan->billable($organization);
        $neverSubscribed = null;
        $eligible = [];

        foreach ($plans as $plan) {
            // Any row of any status: a cancelled subscription used the trial up.
            $eligible[$plan->key] = $billable && $plan->trialDays !== null
                && ($neverSubscribed ??= ! $this->context->runAs($organization, fn (): bool => Subscription::query()->exists()));
        }

        return $eligible;
    }
}
