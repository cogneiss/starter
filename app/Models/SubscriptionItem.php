<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\SubscriptionItemFactory;
use Laravel\Cashier\SubscriptionItem as CashierSubscriptionItem;

/**
 * One price line of a subscription. It has no organization column and is
 * reached only through its subscription, which carries the scope and the policy.
 */
final class SubscriptionItem extends CashierSubscriptionItem
{
    /**
     * @return SubscriptionItemFactory
     */
    protected static function newFactory()
    {
        return SubscriptionItemFactory::new();
    }
}
