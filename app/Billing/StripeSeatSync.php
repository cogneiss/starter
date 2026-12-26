<?php

declare(strict_types=1);

namespace App\Billing;

use App\Contracts\SeatSync;
use App\Models\Organization;
use App\Models\Subscription;
use App\Support\OrganizationContext;

/**
 * Sends the number of active members to Stripe as the subscription quantity,
 * and only when it differs from what the subscription already says.
 */
final readonly class StripeSeatSync implements SeatSync
{
    public function __construct(
        private PlanSeatGuard $seats,
        private BillingGateway $gateway,
        private OrganizationContext $context,
        private PlanCatalog $catalog,
    ) {}

    public function sync(Organization $organization): void
    {
        $subscription = $this->context->runAs(
            $organization,
            fn (): mixed => $organization->subscription(CashierBillingGateway::SUBSCRIPTION),
        );

        if (! $subscription instanceof Subscription || ! $subscription->valid()) {
            return;
        }

        $quantity = max($this->seats->activeMembers($organization), config()->integer('billing.seat_sync_minimum'));

        // A multi-price subscription carries no quantity of its own; its plan's item does.
        $current = $subscription->stripe_price === null
            ? ($this->catalog->lineFor($subscription)->quantity ?? $subscription->quantity)
            : $subscription->quantity;

        if ($current !== $quantity) {
            $this->gateway->updateQuantity($organization, $quantity);
        }
    }
}
