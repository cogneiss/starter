<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Billing\Plan;
use App\Billing\PlanCatalog;
use App\Data\BillingPricingPlanData;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The public price list, read from the plan catalog Checkout uses. It does not
 * exist while billing is off.
 */
final readonly class PricingController
{
    public function __invoke(PlanCatalog $catalog): Response
    {
        abort_unless(config()->boolean('billing.enabled'), 404);

        $default = $catalog->default();

        $plans = array_values(array_filter(
            $catalog->all(),
            fn (Plan $plan): bool => $plan->key === $default->key || $plan->purchasable(),
        ));

        return Inertia::render('pricing', [
            'plans' => array_map(BillingPricingPlanData::fromPlan(...), $plans),
            'currency' => $catalog->currency(),
        ]);
    }
}
