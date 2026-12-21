<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\AttachScannedMedia;
use App\Enums\KnownFeatures;
use App\Http\Requests\StoreMemberAvatarRequest;
use App\Jobs\ScanTempUpload;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\TempUpload;
use App\Models\User;
use App\Support\OrganizationContext;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\UploadedFile;
use Inertia\Inertia;
use Laravel\Pennant\Feature;

/**
 * Both routes act on the signed-in person's own membership of the bound
 * organization, so there is no id in the address to point at somebody else's.
 */
final readonly class MemberAvatarController
{
    public function store(
        StoreMemberAvatarRequest $request,
        OrganizationContext $context,
        AttachScannedMedia $action,
        #[CurrentUser] User $user,
    ): RedirectResponse {
        abort_unless(Feature::active(KnownFeatures::MediaLibrary->value), 404);

        $organization = $context->get();
        assert($organization instanceof Organization);

        $file = $request->file('avatar');
        assert($file instanceof UploadedFile);

        $disk = config()->string('uploads.disk');

        $upload = TempUpload::query()->create([
            'user_id' => $user->id,
            'disk' => $disk,
            'path' => (string) $file->store('member-avatars', $disk),
            'original_name' => $file->getClientOriginalName(),
            'mime' => (string) $file->getMimeType(),
            'size' => $file->getSize(),
            'expires_at' => now()->addHours(config()->integer('uploads.ttl_hours')),
        ]);

        // Known limit: the scan runs inside the request, which is fine for a
        // file of at most 1 MB; a slow remote scanner would want a queued
        // scan and a pending state in the interface.
        dispatch_sync(new ScanTempUpload($upload->id, $organization->id));

        $action->handle($this->membership($user, $organization), $upload->refresh(), 'avatar');

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('ui.member_avatar.saved'),
        ]);

        return to_route('user-profile.edit');
    }

    public function destroy(OrganizationContext $context, #[CurrentUser] User $user): RedirectResponse
    {
        $organization = $context->get();
        assert($organization instanceof Organization);

        $this->membership($user, $organization)->clearMediaCollection('avatar');

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('ui.member_avatar.removed'),
        ]);

        return to_route('user-profile.edit');
    }

    private function membership(User $user, Organization $organization): OrganizationMembership
    {
        return $organization->memberships()->where('user_id', $user->id)->firstOrFail();
    }
}
