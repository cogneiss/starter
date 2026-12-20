<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\UpdateOrganizationLogo;
use App\Http\Requests\StoreOrganizationLogoRequest;
use App\Jobs\ScanTempUpload;
use App\Models\Organization;
use App\Models\TempUpload;
use App\Models\User;
use App\Support\OrganizationContext;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Both routes act on the organization the request is bound to, so there is no
 * id in the address to point at somebody else's organization.
 */
final readonly class OrganizationLogoController
{
    public function store(
        StoreOrganizationLogoRequest $request,
        OrganizationContext $context,
        UpdateOrganizationLogo $action,
        #[CurrentUser] User $user,
    ): RedirectResponse {
        $organization = $context->get();
        assert($organization instanceof Organization);

        Gate::authorize('update', $organization);

        $file = $request->file('logo');
        assert($file instanceof UploadedFile);

        $disk = config()->string('uploads.disk');

        $upload = TempUpload::query()->create([
            'user_id' => $user->id,
            'disk' => $disk,
            'path' => (string) $file->store('organization-logos', $disk),
            'original_name' => $file->getClientOriginalName(),
            'mime' => (string) $file->getMimeType(),
            'size' => $file->getSize(),
            'expires_at' => now()->addHours(config()->integer('uploads.ttl_hours')),
        ]);

        // Known limit: the scan runs inside the request, which is fine for a
        // file of at most 1 MB; a slow remote scanner would want a queued
        // scan and a pending state in the interface.
        dispatch_sync(new ScanTempUpload($upload->id, $organization->id));

        $action->handle($organization, $upload->refresh());

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('ui.organization_logo.saved'),
        ]);

        return to_route('organization.edit');
    }

    public function destroy(OrganizationContext $context, UpdateOrganizationLogo $action): RedirectResponse
    {
        $organization = $context->get();
        assert($organization instanceof Organization);

        Gate::authorize('update', $organization);

        $action->remove($organization);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('ui.organization_logo.removed'),
        ]);

        return to_route('organization.edit');
    }
}
