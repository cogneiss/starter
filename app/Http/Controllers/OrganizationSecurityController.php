<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\UpdateOrganizationSecurity;
use App\Data\OrganizationSecurityData;
use App\Http\Requests\UpdateOrganizationSecurityRequest;
use App\Models\Organization;
use App\Support\OrganizationContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final readonly class OrganizationSecurityController
{
    public function edit(Request $request, OrganizationContext $context): Response
    {
        $organization = $context->get();
        assert($organization instanceof Organization);

        Gate::authorize('update', $organization);

        return Inertia::render('organization/security', [
            'security' => OrganizationSecurityData::fromModel($organization, $request->ip()),
        ]);
    }

    public function update(UpdateOrganizationSecurityRequest $request, OrganizationContext $context, UpdateOrganizationSecurity $action): RedirectResponse
    {
        $organization = $context->get();
        assert($organization instanceof Organization);

        Gate::authorize('update', $organization);

        $minutes = $request->input('idle_timeout_minutes');

        $action->handle($organization, $request->ranges(), is_numeric($minutes) ? (int) $minutes : null);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Security settings updated.'),
        ]);

        return to_route('organization-security.edit');
    }
}
