<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\CreateUser;
use App\Actions\DeleteUser;
use App\Http\Requests\CreateUserRequest;
use App\Http\Requests\DeleteUserRequest;
use App\Models\OrganizationInvitation;
use App\Models\User;
use App\Support\FormFriction;
use App\Support\PlatformSettings;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

final readonly class UserController
{
    public function create(Request $request, FormFriction $friction, PlatformSettings $settings): Response
    {
        // A waitlist approval mail links here with the address signed in. A link
        // that was changed or has expired is refused rather than ignored, so the
        // person learns why the form is not filled in.
        abort_if($request->query->has('signature') && ! $request->hasValidSignature(), 403);

        $signed = $request->hasValidSignature();

        // An invitation mail links here with its token. A token that no longer
        // opens a pending invitation is dropped, so the form falls back to the
        // signup mode's own rule.
        $invitation = OrganizationInvitation::findByToken($request->string('invitation')->value());
        $invitation = $invitation?->isPending() === true ? $invitation : null;

        return Inertia::render('user/create', [
            'signupMode' => $settings->signupMode(),
            'email' => $invitation instanceof OrganizationInvitation
                ? $invitation->email
                : ($signed ? $request->string('email')->lower()->value() : ''),
            'invitation' => $invitation instanceof OrganizationInvitation ? $request->string('invitation')->value() : '',
            'expires' => $signed ? $request->string('expires')->value() : '',
            'signature' => $signed ? $request->string('signature')->value() : '',
            'friction' => $friction->props(),
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]);
    }

    public function store(CreateUserRequest $request, CreateUser $action): RedirectResponse
    {
        /** @var array<string, mixed> $attributes */
        $attributes = $request->safe()->except(['password', 'terms']);

        $user = $action->handle(
            $attributes,
            $request->string('password')->value(),
            ['expires' => $request->input('expires'), 'signature' => $request->input('signature')],
            invitationToken: $request->string('invitation')->value(),
        );

        Auth::login($user);

        $request->session()->regenerate();

        return redirect()->intended(route('dashboard', absolute: false));
    }

    public function destroy(DeleteUserRequest $request, #[CurrentUser] User $user, DeleteUser $action): RedirectResponse
    {
        $action->handle($user);

        Auth::guard('web')->forgetUser();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return to_route('home');
    }
}
