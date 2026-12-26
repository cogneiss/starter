<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\UpdateUser;
use App\Enums\KnownFeatures;
use App\Http\Requests\UpdateUserRequest;
use App\Models\User;
use App\Support\PhoneVerification;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Pennant\Feature;

final readonly class UserProfileController
{
    public function edit(Request $request, #[CurrentUser] User $user, PhoneVerification $verification): Response
    {
        return Inertia::render('user-profile/edit', [
            'phone' => $user->phone,
            'phoneVerification' => $verification->summary($user),
            'status' => $request->session()->get('status'),
            'avatarPlanGated' => ! Feature::active(KnownFeatures::MediaLibrary->value),
        ]);
    }

    public function update(UpdateUserRequest $request, #[CurrentUser] User $user, UpdateUser $action): RedirectResponse
    {
        $action->handle($user, $request->validated());

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Profile updated.'),
        ]);

        return to_route('user-profile.edit');
    }
}
