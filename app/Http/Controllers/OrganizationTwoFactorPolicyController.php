<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\UpdateTwoFactorPolicy;
use App\Http\Requests\UpdateTwoFactorPolicyRequest;
use App\Models\Organization;
use App\Support\OrganizationContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

final readonly class OrganizationTwoFactorPolicyController
{
    public function update(UpdateTwoFactorPolicyRequest $request, OrganizationContext $context, UpdateTwoFactorPolicy $action): RedirectResponse
    {
        $organization = $context->get();
        assert($organization instanceof Organization);

        Gate::authorize('update', $organization);

        $action->handle($organization, $request->roleIds(), $request->graceDays());

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Security settings updated.'),
        ]);

        return to_route('organization-security.edit');
    }
}
