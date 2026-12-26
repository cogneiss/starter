<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\SwitchOrganization;
use App\Http\Requests\UpdateOrganizationSwitchRequest;
use App\Models\Organization;
use App\Models\User;
use App\Support\OrganizationUrl;
use Illuminate\Container\Attributes\CurrentUser;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

final readonly class OrganizationSwitchController
{
    public function update(UpdateOrganizationSwitchRequest $request, #[CurrentUser] User $user, SwitchOrganization $action, OrganizationUrl $urls): Response
    {
        $organization = Organization::query()->findOrFail($request->string('organization')->value());

        $action->handle($user, $organization);

        // In subdomain mode the host names the organization, so the browser has
        // to move to the chosen one. A slug that cannot be a host stays put.
        $url = config('organizations.resolver') === 'subdomain'
            ? $urls->to($organization, route('dashboard', absolute: false))
            : null;

        if ($url === null) {
            return back();
        }

        return $request->hasHeader('X-Inertia') ? Inertia::location($url) : redirect()->away($url, 303);
    }
}
