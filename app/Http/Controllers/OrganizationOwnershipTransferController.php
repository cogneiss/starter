<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\TransferOrganizationOwnership;
use App\Http\Requests\TransferOrganizationOwnershipRequest;
use App\Models\Organization;
use App\Models\User;
use App\Support\OrganizationContext;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;
use Inertia\Inertia;

final readonly class OrganizationOwnershipTransferController
{
    public function store(TransferOrganizationOwnershipRequest $request, #[CurrentUser] User $user, TransferOrganizationOwnership $action, OrganizationContext $context): RedirectResponse
    {
        $organization = $context->get();
        assert($organization instanceof Organization);

        $id = $request->string('membership')->value();
        abort_unless(Str::isUuid($id), 404);

        $actor = $organization->memberships()->where('user_id', $user->id)->firstOrFail();
        $target = $organization->memberships()->findOrFail($id);

        $action->handle($actor, $target);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Ownership transferred.'),
        ]);

        return to_route('organization-member.edit');
    }
}
