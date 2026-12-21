<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\DecideAccessRequest;
use App\Data\AccessRequestData;
use App\Enums\AccessRequestStatus;
use App\Enums\KnownFeatures;
use App\Http\Requests\DecideAccessRequestRequest;
use App\Models\OrganizationAccessRequest;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Pennant\Feature;

final readonly class OrganizationAccessRequestController
{
    /**
     * Known limit: the newest 100 requests of the chosen status; an organization
     * that gets more than that in one state needs the list kit and a resource.
     */
    private const int LIMIT = 100;

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', OrganizationAccessRequest::class);

        $status = AccessRequestStatus::tryFrom($request->string('status')->value()) ?? AccessRequestStatus::Pending;

        return Inertia::render('organization-access-request/index', [
            'status' => $status,
            'planGated' => ! Feature::active(KnownFeatures::DomainJoin->value),
            'requests' => OrganizationAccessRequest::query()
                ->with('user')
                ->where('status', $status)
                ->latest()
                ->limit(self::LIMIT)
                ->get()
                ->map(fn (OrganizationAccessRequest $item): AccessRequestData => AccessRequestData::fromModel($item))
                ->values()
                ->all(),
        ]);
    }

    public function update(OrganizationAccessRequest $accessRequest, DecideAccessRequestRequest $request, #[CurrentUser] User $user, DecideAccessRequest $action): RedirectResponse
    {
        Gate::authorize('update', $accessRequest);

        $approve = $request->string('decision')->value() === 'approve';

        $action->handle($accessRequest, $user, $approve);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __($approve ? 'ui.access_requests.approved' : 'ui.access_requests.rejected'),
        ]);

        return to_route('organization-access-request.index');
    }
}
