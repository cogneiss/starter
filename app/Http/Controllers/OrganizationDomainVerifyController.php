<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\VerifyOrganizationDomain;
use App\Models\OrganizationDomain;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

final readonly class OrganizationDomainVerifyController
{
    public function __invoke(OrganizationDomain $domain, VerifyOrganizationDomain $action): RedirectResponse
    {
        Gate::authorize('verify', $domain);

        $action->handle($domain);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('ui.organization_domains.verified'),
        ]);

        return to_route('organization-domain.index');
    }
}
