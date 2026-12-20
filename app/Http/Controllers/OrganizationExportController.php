<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\RequestOrganizationExport;
use App\Data\OrganizationExportData;
use App\Enums\OrganizationExportStatus;
use App\Models\Activity;
use App\Models\Organization;
use App\Models\OrganizationExport;
use App\Models\User;
use App\Support\OrganizationContext;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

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

    /**
     * The signed middleware refused tampered and expired links, and route
     * binding runs through the organization scope, so another organization's
     * id is a 404. The policy is checked again here on purpose: a link that
     * was handed to somebody who has since lost the permission stops working.
     */
    public function download(OrganizationExport $export, #[CurrentUser] User $user): StreamedResponse
    {
        Gate::authorize('download', $export);

        if ($export->hasLapsed()) {
            if ($export->status !== OrganizationExportStatus::Expired) {
                $export->expire();
            }

            abort(410);
        }

        abort_unless(
            $export->status === OrganizationExportStatus::Ready
                && $export->path !== null
                && Storage::disk($export->disk)->exists($export->path),
            404,
        );

        Activity::query()->create([
            'organization_id' => $export->organization_id,
            'log_name' => 'audit',
            'description' => 'An organization data export was downloaded.',
            'event' => 'export.downloaded',
            'causer_type' => $user->getMorphClass(),
            'causer_id' => $user->id,
            'properties' => ['export_id' => $export->id],
        ]);

        return Storage::disk($export->disk)->download($export->path, 'organization-export.zip');
    }
}
