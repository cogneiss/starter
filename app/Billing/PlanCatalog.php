<?php

declare(strict_types=1);

namespace App\Billing;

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
}
