<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Billing\CreditPackCatalog;
use App\Billing\CurrentPlan;
use App\Models\Organization;
use App\Support\OrganizationContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * The credit pack to buy. Only a pack with a Stripe price can be chosen. The
 * return URLs are never part of the request.
 */
final class StartCreditPackCheckoutRequest extends FormRequest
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
        return [
            'pack' => ['required', 'string', Rule::in(array_keys(resolve(CreditPackCatalog::class)->all()))],
        ];
    }
}
