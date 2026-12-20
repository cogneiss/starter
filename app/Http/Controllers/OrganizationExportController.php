<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\RequestOrganizationExport;
use App\Data\OrganizationExportData;
use App\Models\Organization;
use App\Models\OrganizationExport;
use App\Models\User;
use App\Support\OrganizationContext;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final readonly class OrganizationExportController
{
    public function index(): Response
    {
        Gate::authorize('viewAny', OrganizationExport::class);

        return Inertia::render('organization/exports', [
            'exports' => OrganizationExport::query()
                ->with('requestedBy')
                ->latest()
                ->limit(20)
                ->get()
                ->map(fn (OrganizationExport $export): OrganizationExportData => OrganizationExportData::fromModel($export)),
        ]);
    }

    public function store(OrganizationContext $context, #[CurrentUser] User $user, RequestOrganizationExport $request): RedirectResponse
    {
        Gate::authorize('create', OrganizationExport::class);

        $organization = $context->get();
        assert($organization instanceof Organization);

        abort_if(! $request->handle($organization, $user) instanceof OrganizationExport, 409, __('ui.organization_export.busy'));

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('ui.organization_export.requested'),
        ]);

        return to_route('organization-export.index');
    }
}
