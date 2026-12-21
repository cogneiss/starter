<?php

declare(strict_types=1);

namespace App\Models;

use App\Concerns\BelongsToOrganization;
use Database\Factories\SubscriptionFactory;
use Laravel\Cashier\Subscription as CashierSubscription;

/**
 * An organization's Stripe subscription: Cashier's model, scoped to the
 * organization like every other organization-owned table.
 */
final class Subscription extends CashierSubscription
{
    use BelongsToOrganization;

    /**
     * @return SubscriptionFactory
     */
    protected static function newFactory()
    {
        return SubscriptionFactory::new();
    }
}
