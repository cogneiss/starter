<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\UpdateAiAutoTopUp;
use App\Http\Controllers\Concerns\ResolvesBillableOrganization;
use App\Http\Requests\UpdateAiAutoTopUpRequest;
use App\Models\User;
use App\Support\OrganizationContext;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Lang;
use Inertia\Inertia;

/**
 * Saves the choice to buy an AI credit pack by itself when the balance runs
 * low. It charges nothing: the charge is made elsewhere.
 */
final readonly class OrganizationBillingCreditAutoTopUpController
{
    use ResolvesBillableOrganization;

    public function update(UpdateAiAutoTopUpRequest $request, OrganizationContext $context, #[CurrentUser] User $user, UpdateAiAutoTopUp $action): RedirectResponse
    {
        $organization = $this->billable($context);

        $input = $request->boolean('enabled')
            ? [
                'enabled' => true,
                'pack' => $request->string('pack')->value(),
                'threshold_micros' => $request->integer('threshold_micros'),
                'monthly_limit' => $request->integer('monthly_limit'),
            ]
            : ['enabled' => false];

        $action->handle($organization, $user, $input);

        Inertia::flash('toast', ['type' => 'success', 'message' => Lang::string('ui.billing.credits.auto.saved')]);

        return to_route('organization-billing.show');
    }
}
