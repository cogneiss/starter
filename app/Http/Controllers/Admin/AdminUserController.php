<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Actions\DisableUser;
use App\Actions\EnableUser;
use App\Http\Requests\UpdateUserStatusRequest;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/**
 * Switches an account on or off. Reaching it already took the platform gate,
 * so a non-admin gets a 404 like the rest of `/admin`. The route binding skips
 * soft-deleted rows, so an anonymised account is a 404 too.
 */
final readonly class AdminUserController
{
    public function update(UpdateUserStatusRequest $request, User $user, #[CurrentUser] User $admin, DisableUser $disable, EnableUser $enable): RedirectResponse
    {
        if ($request->boolean('is_active')) {
            $enable->handle($admin, $user);
            $message = __('ui.admin_users.enabled');
        } else {
            $disable->handle($admin, $user);
            $message = __('ui.admin_users.disabled');
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back();
    }
}
