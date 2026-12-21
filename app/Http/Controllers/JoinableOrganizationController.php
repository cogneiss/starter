<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\DiscoverJoinableOrganizations;
use App\Actions\JoinOrganizationByDomain;
use App\Actions\RequestOrganizationAccess;
use App\Actions\WithdrawAccessRequest;
use App\Data\JoinableOrganizationData;
use App\Enums\AccessRequestStatus;
use App\Enums\DomainJoinMode;
use App\Enums\KnownFeatures;
use App\Http\Requests\JoinOrganizationRequest;
use App\Models\OrganizationAccessRequest;
use App\Models\OrganizationDomain;
use App\Models\User;
use App\Support\RowSecurity;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Pennant\Feature;

/**
 * The person-level side of domain join. It sits outside the organization group:
 * the person may have nothing bound, and the lookups cross organizations inside
 * the actions on purpose.
 */
final readonly class JoinableOrganizationController
{
    public function index(#[CurrentUser] User $user, DiscoverJoinableOrganizations $discover): Response
    {
        $domains = $discover->handle($user)->filter(fn (OrganizationDomain $domain): bool => $this->joinOffered($domain));

        // Cross-organization on purpose: the person's own pending requests, whichever organization holds them.
        $pending = RowSecurity::bypass(fn (): Collection => OrganizationAccessRequest::withoutOrganizationScope()
            ->where('user_id', $user->id)
            ->where('status', AccessRequestStatus::Pending)
            ->get()
            ->mapWithKeys(fn (OrganizationAccessRequest $item): array => [$item->organization_id => $item->id]));

        return Inertia::render('organization-join/index', [
            'organizations' => $domains
                ->map(fn (OrganizationDomain $domain): JoinableOrganizationData => JoinableOrganizationData::fromModel($domain, $pending->get($domain->organization_id)))
                ->values()
                ->all(),
        ]);
    }

    public function store(
        JoinOrganizationRequest $request,
        #[CurrentUser] User $user,
        DiscoverJoinableOrganizations $discover,
        JoinOrganizationByDomain $join,
        RequestOrganizationAccess $ask,
    ): RedirectResponse {
        $domain = $discover->handle($user)->firstWhere('id', $request->string('domain_id')->value());

        abort_unless($domain instanceof OrganizationDomain && $this->joinOffered($domain), 404);

        if ($domain->join_mode === DomainJoinMode::Auto) {
            $join->handle($user, $domain);

            Inertia::flash('toast', ['type' => 'success', 'message' => __('ui.domain_join.joined', ['organization' => $domain->organization->name])]);

            return to_route('dashboard');
        }

        $ask->handle($user, $domain);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('ui.domain_join.requested', ['organization' => $domain->organization->name])]);

        return to_route('organization-join.index');
    }

    public function destroy(string $accessRequest, #[CurrentUser] User $user, WithdrawAccessRequest $withdraw): RedirectResponse
    {
        $withdraw->handle($user, $accessRequest);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('ui.domain_join.withdrawn')]);

        return to_route('organization-join.index');
    }

    /**
     * An organization on a plan without domain join stops offering it, so
     * nobody new joins or asks; requests already pending stay decidable.
     */
    private function joinOffered(OrganizationDomain $domain): bool
    {
        return RowSecurity::bypass(fn (): bool => Feature::for($domain->organization)->active(KnownFeatures::DomainJoin->value));
    }
}
