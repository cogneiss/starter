<?php

declare(strict_types=1);

namespace App\Billing;

use App\Models\Subscription;
use App\Models\SubscriptionItem;
use RuntimeException;

/**
 * Reads the plans from config/billing.php. The catalog is config, never a table.
 */
final class PlanCatalog
{
    /**
     * @return array<string, Plan>
     */
    public function all(): array
    {
        $plans = [];

        foreach (config()->array('billing.plans') as $key => $definition) {
            if (is_string($key) && is_array($definition)) {
                /** @var array<string, mixed> $definition */
                $plans[$key] = Plan::fromConfig($key, $definition);
            }
        }

        return $plans;
    }

    public function find(string $key): ?Plan
    {
        return $this->all()[$key] ?? null;
    }

    public function forPrice(string $price): ?Plan
    {
        foreach ($this->all() as $plan) {
            if ($plan->hasPrice($price)) {
                return $plan;
            }
        }

        return null;
    }

    public function default(): Plan
    {
        $key = config()->string('billing.default_plan');

        return $this->find($key) ?? throw new RuntimeException("billing.default_plan names an unknown plan: {$key}");
    }

    /**
     * The plan line of a subscription. A single-price subscription answers from
     * its own price and quantity; one with several items, whose own price is
     * null, answers from the first item whose price is in the catalog.
     */
    public function lineFor(Subscription $subscription): ?PlanLine
    {
        $price = $subscription->stripe_price;

        if (is_string($price)) {
            return $this->line($price, $subscription->quantity);
        }

        $subscription->loadMissing('items');

        foreach ($subscription->items as $item) {
            /** @var SubscriptionItem $item */
            $line = $this->line($item->stripe_price, $item->quantity);

            if ($line instanceof PlanLine) {
                return $line;
            }
        }

        return null;
    }

    /**
     * The upper-case currency Cashier charges in; USD when the setting is blank.
     */
    public function currency(): string
    {
        $currency = config('cashier.currency');

        return is_string($currency) && $currency !== '' ? mb_strtoupper($currency) : 'USD';
    }

    private function line(string $price, ?int $quantity): ?PlanLine
    {
        $plan = $this->forPrice($price);
        $interval = $plan?->intervalForPrice($price);

        return $plan instanceof Plan && $interval !== null
            ? new PlanLine($plan, $interval, $price, $quantity ?? 1)
            : null;
    }
}
