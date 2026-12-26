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
     * The usage prices a Checkout for the plan and interval adds: one per meter
     * that has an event name and a price. Empty when no meter is set up, and
     * then Checkout is exactly what it was without metering.
     *
     * @return list<string>
     */
    public function meteredPrices(Plan $plan, string $interval): array
    {
        $prices = [];

        foreach (array_keys(config()->array('billing.meters')) as $meter) {
            $price = $plan->meteredPrice((string) $meter, $interval);

            if ($price !== null && filled(config("billing.meters.{$meter}.event_name"))) {
                $prices[] = $price;
            }
        }

        return $prices;
    }

    /**
     * The intervals whose Checkout adds a usage line today.
     *
     * @return list<string>
     */
    public function meteredIntervals(Plan $plan): array
    {
        return array_values(array_filter($plan->intervals(), fn (string $interval): bool => $this->meteredPrices($plan, $interval) !== []));
    }

    /**
     * Whether the subscription holds a usage line, so the portal cannot change its plan.
     */
    public function hasMeteredLine(Subscription $subscription): bool
    {
        $prices = [];

        foreach ($this->all() as $plan) {
            $prices = [...$prices, ...$plan->meteredPriceIds()];
        }

        return $subscription->items()->whereIn('stripe_price', $prices)->exists();
    }

    /**
     * The Stripe price of an invoice or subscription line, from either shape
     * Stripe sends: `price.id` or `pricing.price_details.price`.
     */
    public function priceOf(mixed $line): ?string
    {
        $price = data_get($line, 'price.id', data_get($line, 'pricing.price_details.price'));

        return is_string($price) ? $price : null;
    }

    /**
     * The first line of a payload whose price is a catalog plan price, so a
     * usage line in front of it is skipped.
     */
    public function planLineIn(mixed $lines): mixed
    {
        foreach (is_array($lines) ? $lines : [] as $line) {
            $price = $this->priceOf($line);

            if ($price !== null && $this->forPrice($price) instanceof Plan) {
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
