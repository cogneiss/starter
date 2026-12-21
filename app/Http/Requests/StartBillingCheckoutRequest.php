<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Billing\CurrentPlan;
use App\Billing\Plan;
use App\Billing\PlanCatalog;
use App\Models\Organization;
use App\Support\OrganizationContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * The plan and billing interval to start. Only a plan that has a Stripe price
 * can be chosen: the free default plan is what an organization is on without
 * a subscription. The return URLs are never part of the request.
 */
final class StartBillingCheckoutRequest extends FormRequest
{
    /**
     * Billing off or a personal organization is a 404 and a missing gate a 403,
     * both before the body is looked at.
     */
    public function authorize(): bool
    {
        $organization = resolve(OrganizationContext::class)->get();

        abort_unless($organization instanceof Organization && resolve(CurrentPlan::class)->billable($organization), 404);

        return Gate::allows('manageBilling', $organization);
    }

    /**
     * @return array<string, array<mixed>>
     */
    public function rules(): array
    {
        $purchasable = array_filter(
            resolve(PlanCatalog::class)->all(),
            fn (Plan $plan): bool => array_filter($plan->stripePrices) !== [],
        );

        return [
            'plan' => ['required', 'string', Rule::in(array_keys($purchasable))],
            'interval' => ['required', 'string', Rule::in(['monthly', 'yearly'])],
        ];
    }
}
