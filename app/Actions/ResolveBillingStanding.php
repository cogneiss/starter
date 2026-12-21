<?php

declare(strict_types=1);

namespace App\Actions;

use App\Enums\BillingStanding;
use App\Models\Organization;
use App\Models\Subscription;
use App\Support\OrganizationContext;
use Illuminate\Support\Facades\Cache;

/**
 * The payment standing of an organization, read from its newest subscription.
 * Billing off, a personal organization that is exempt, and no subscription at
 * all (the free default plan) are Good. Cached 60 s under the organization's
 * `standing` key, which the billing webhook listener forgets.
 */
final readonly class ResolveBillingStanding
{
    public const int TTL_SECONDS = 60;

    /** @var list<string> */
    private const array RESTRICTED_STATUSES = ['unpaid', 'incomplete_expired'];

    /** @var list<string> */
    private const array GRACE_STATUSES = ['past_due', 'incomplete'];

    public function __construct(private OrganizationContext $context) {}

    public function handle(?Organization $organization): BillingStanding
    {
        if (! $organization instanceof Organization || ! $this->billable($organization)) {
            return BillingStanding::Good;
        }

        $value = Cache::remember(
            $organization->cacheKey('standing'),
            self::TTL_SECONDS,
            fn (): string => $this->resolve($organization)->value,
        );

        return BillingStanding::from($value);
    }

    private function billable(Organization $organization): bool
    {
        return config()->boolean('billing.enabled')
            && (! $organization->personal || ! config()->boolean('billing.exempt_personal'));
    }

    private function resolve(Organization $organization): BillingStanding
    {
        $subscription = $this->context->runAs(
            $organization,
            fn (): ?Subscription => Subscription::query()->latest()->orderByDesc('id')->first(),
        );

        if (! $subscription instanceof Subscription) {
            return BillingStanding::Good;
        }

        $status = $subscription->stripe_status;

        if (in_array($status, self::RESTRICTED_STATUSES, true)) {
            return BillingStanding::Restricted;
        }

        if (! in_array($status, self::GRACE_STATUSES, true)) {
            return BillingStanding::Good;
        }

        // Known limit: Stripe's payload gives no "past due since" field, so the
        // grace clock starts at the row's last update, which the webhook writes
        // when the status flips. A later non-status update (quantity change)
        // restarts it. Upgrade path: store `past_due_since` on the subscription.
        $since = $status === 'incomplete' ? $subscription->created_at : $subscription->updated_at;

        return $since !== null && $since->addDays(config()->integer('billing.past_due_grace_days'))->isFuture()
            ? BillingStanding::Grace
            : BillingStanding::Restricted;
    }
}
