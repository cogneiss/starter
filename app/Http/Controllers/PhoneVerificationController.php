<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\VerifyPhone;
use App\Http\Requests\VerifyPhoneRequest;
use App\Models\User;
use App\Support\PhoneVerification;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

final readonly class PhoneVerificationController
{
    public function store(VerifyPhoneRequest $request, #[CurrentUser] User $user, PhoneVerification $verification, VerifyPhone $action): RedirectResponse
    {
        abort_unless($verification->enabled(), 404);

        $action->handle($user, $request->string('code')->toString());

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('ui.phone.confirmed'),
        ]);

        return to_route('user-profile.edit');
    }
}
