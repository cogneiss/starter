<?php

declare(strict_types=1);

namespace App\Billing;

use App\Models\Organization;
use App\Models\Subscription;
use App\Support\OrganizationContext;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * The plan an organization is on, derived from its live subscription's price.
 * Never read the subscriptions table for a plan anywhere else.
 */
final readonly class CurrentPlan
{
    public const int TTL_SECONDS = 60;

    public function __construct(private PlanCatalog $catalog, private OrganizationContext $context) {}

    public function for(?Organization $organization): Plan
    {
        if (! $organization instanceof Organization || ! $this->billable($organization)) {
            return $this->catalog->default();
        }

        $key = Cache::remember(
            $organization->cacheKey('plan'),
            self::TTL_SECONDS,
            fn (): string => $this->resolve($organization)->key,
        );

        return $this->catalog->find($key) ?? $this->catalog->default();
    }

    /**
     * Whether billing applies to the organization at all: switched on, and not
     * a personal organization while those are exempt.
     */
    public function billable(Organization $organization): bool
    {
        return config()->boolean('billing.enabled')
            && (! $organization->personal || ! config()->boolean('billing.exempt_personal'));
    }

    private function resolve(Organization $organization): Plan
    {
        $subscription = $this->context->runAs(
            $organization,
            fn (): ?Subscription => Subscription::query()->latest()->get()
                // Cashier's valid() accepts a future trial end whatever the
                // status, so a canceled row is ruled out first.
                ->first(fn (Subscription $subscription): bool => $subscription->stripe_status !== 'canceled'
                    && ($subscription->valid() || $subscription->stripe_status === 'past_due')),
        );

        if (! $subscription instanceof Subscription) {
            return $this->catalog->default();
        }

        $line = $this->catalog->lineFor($subscription);

        if (! $line instanceof PlanLine) {
            // Price ids only; a multi-item subscription has no price of its own.
            Log::warning('Subscription price maps to no plan', is_string($subscription->stripe_price)
                ? ['price' => $subscription->stripe_price]
                : ['items' => $subscription->items->pluck('stripe_price')->all()]);
        }

        return $line instanceof PlanLine ? $line->plan : $this->catalog->default();
    }
}
