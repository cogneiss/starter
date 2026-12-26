<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Actions\UpdatePlatformSettings;
use App\Data\PlatformSettingsData;
use App\Enums\SignupMode;
use App\Http\Requests\UpdatePlatformSettingsRequest;
use App\Models\User;
use App\Support\PlatformSettings;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The platform-wide settings form. Reaching it already took the platform gate,
 * so a non-admin gets a 404 like the rest of `/admin`.
 */
final readonly class AdminPlatformSettingController
{
    public function edit(PlatformSettings $settings): Response
    {
        return Inertia::render('admin/settings', [
            'settings' => new PlatformSettingsData($settings->signupMode(), $settings->aiKillSwitch(), implode("\n", $settings->allowedEmailSenders())),
        ]);
    }

    public function update(UpdatePlatformSettingsRequest $request, #[CurrentUser] User $admin, UpdatePlatformSettings $update): RedirectResponse
    {
        $update->handle(
            $admin,
            SignupMode::from($request->string('signup_mode')->value()),
            $request->boolean('ai_kill_switch'),
            $request->string('allowed_email_senders')->value(),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => __('ui.platform_settings.saved')]);

        return to_route('admin.settings.edit');
    }
}
