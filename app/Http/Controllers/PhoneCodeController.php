<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\SendPhoneCode;
use App\Models\User;
use App\Support\PhoneVerification;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

final readonly class PhoneCodeController
{
    public function store(Request $request, #[CurrentUser] User $user, PhoneVerification $verification, SendPhoneCode $action): RedirectResponse
    {
        abort_unless($verification->enabled(), 404);

        $action->handle($user, (string) $request->ip());

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('ui.phone.sent'),
        ]);

        return to_route('user-profile.edit');
    }
}
