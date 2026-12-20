<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\LeaveOrganization;
use App\Http\Requests\LeaveOrganizationRequest;
use App\Models\Organization;
use App\Models\User;
use App\Support\OrganizationContext;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

final readonly class OrganizationLeaveController
{
    public function store(LeaveOrganizationRequest $request, #[CurrentUser] User $user, LeaveOrganization $action, OrganizationContext $context): RedirectResponse
    {
        $organization = $context->get();
        assert($organization instanceof Organization);

        $membership = $organization->memberships()->where('user_id', $user->id)->firstOrFail();

        $action->handle($membership);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('You left the organization.'),
        ]);

        return to_route('dashboard');
    }
}
