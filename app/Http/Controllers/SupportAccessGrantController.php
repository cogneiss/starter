<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\GrantSupportAccess;
use App\Actions\RevokeSupportAccess;
use App\Data\SupportAccessGrantData;
use App\Http\Requests\StoreSupportAccessGrantRequest;
use App\Models\SupportAccessGrant;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final readonly class SupportAccessGrantController
{
    public function index(): Response
    {
        Gate::authorize('viewAny', SupportAccessGrant::class);

        $grants = SupportAccessGrant::query()
            ->with(['grantedBy', 'impersonationLogs.impersonator'])
            ->latest()
            ->limit(25)
            ->get()
            ->map(fn (SupportAccessGrant $grant): SupportAccessGrantData => SupportAccessGrantData::fromModel($grant));

        return Inertia::render('organization/support-access', [
            'grants' => $grants->values()->all(),
            'maxHours' => config()->integer('impersonation.grant_max_hours'),
        ]);
    }

    public function store(StoreSupportAccessGrantRequest $request, #[CurrentUser] User $user, GrantSupportAccess $action): RedirectResponse
    {
        Gate::authorize('create', SupportAccessGrant::class);

        $action->handle(
            $user,
            $request->integer('hours'),
            $request->filled('note') ? $request->string('note')->value() : null,
        );

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Support access granted.'),
        ]);

        return to_route('support-access.index');
    }

    public function destroy(SupportAccessGrant $grant, #[CurrentUser] User $user, RevokeSupportAccess $action): RedirectResponse
    {
        Gate::authorize('delete', $grant);

        $action->handle($grant, $user);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Support access revoked.'),
        ]);

        return to_route('support-access.index');
    }
}
