<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Billing\CreditPackCatalog;
use App\Billing\CurrentPlan;
use App\Models\Organization;
use App\Support\OrganizationContext;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Lang;
use Illuminate\Validation\Rule;

/**
 * The automatic top-up choice. Turning it on needs a pack that is for sale, one
 * of the threshold presets, a monthly limit within the platform maximum and an
 * explicit consent to the charges.
 */
final class UpdateAiAutoTopUpRequest extends FormRequest
{
    /**
     * The platform switch off, billing off or a personal organization is a 404
     * and a missing gate a 403, both before the body is looked at.
     */
    public function authorize(): bool
    {
        abort_unless(config()->boolean('billing.auto_top_up.enabled'), 404);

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
            'enabled' => ['required', 'boolean'],
            'pack' => ['exclude_unless:enabled,true', 'required', 'string', Rule::in(array_keys(resolve(CreditPackCatalog::class)->all()))],
            'threshold_micros' => ['exclude_unless:enabled,true', 'required', 'integer', Rule::in(config()->array('billing.auto_top_up.thresholds_micros')), $this->thresholdWithinPackCredit()],
            'monthly_limit' => ['exclude_unless:enabled,true', 'required', 'integer', 'min:1', 'max:'.config()->integer('billing.auto_top_up.max_per_month')],
            'consent' => ['exclude_unless:enabled,true', 'accepted'],
        ];
    }

    /**
     * A threshold above the pack's credit would leave the balance low after a
     * top-up and buy again on the next sweep.
     */
    private function thresholdWithinPackCredit(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $credit = resolve(CreditPackCatalog::class)->find($this->string('pack')->toString())?->creditMicros;

            if ($credit !== null && $this->integer($attribute) > $credit) {
                $fail(Lang::string('ui.billing.credits.auto.threshold_above_credit'));
            }
        };
    }
}
