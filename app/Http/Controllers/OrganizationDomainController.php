<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\AddOrganizationDomain;
use App\Actions\RemoveOrganizationDomain;
use App\Actions\UpdateOrganizationDomainJoin;
use App\Data\OrganizationDomainData;
use App\Enums\DomainJoinMode;
use App\Enums\DomainPurpose;
use App\Enums\KnownFeatures;
use App\Http\Requests\StoreOrganizationDomainRequest;
use App\Http\Requests\UpdateOrganizationDomainRequest;
use App\Models\Organization;
use App\Models\OrganizationDomain;
use App\Models\Role;
use App\Models\User;
use App\Support\OrganizationContext;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Pennant\Feature;

final readonly class OrganizationDomainController
{
    public function index(): Response
    {
        Gate::authorize('viewAny', OrganizationDomain::class);

        return Inertia::render('organization-domain/index', [
            'planGates' => [
                'customDomains' => ! Feature::active(KnownFeatures::CustomDomains->value),
                'domainJoin' => ! Feature::active(KnownFeatures::DomainJoin->value),
            ],
            'roles' => Role::query()
                ->where('organization_id', resolve(OrganizationContext::class)->id())
                ->where('protected', false)
                ->orderBy('name')
                ->pluck('name')
                ->all(),
            'domains' => OrganizationDomain::query()
                ->oldest()
                ->get()
                ->map(fn (OrganizationDomain $domain): OrganizationDomainData => OrganizationDomainData::fromModel($domain))
                ->values()
                ->all(),
        ]);
    }

    public function store(StoreOrganizationDomainRequest $request, OrganizationContext $context, #[CurrentUser] User $user, AddOrganizationDomain $action): RedirectResponse
    {
        Gate::authorize('create', OrganizationDomain::class);

        $organization = $context->get();
        assert($organization instanceof Organization);

        $purpose = DomainPurpose::from($request->string('purpose')->value());

        abort_unless(Feature::active(($purpose === DomainPurpose::Host ? KnownFeatures::CustomDomains : KnownFeatures::DomainJoin)->value), 404);

        $action->handle($organization, $user, $request->string('domain')->value(), $purpose);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('ui.organization_domains.added'),
        ]);

        return to_route('organization-domain.index');
    }

    public function update(OrganizationDomain $domain, UpdateOrganizationDomainRequest $request, #[CurrentUser] User $user, UpdateOrganizationDomainJoin $action): RedirectResponse
    {
        Gate::authorize('update', $domain);

        $mode = DomainJoinMode::tryFrom($request->string('join_mode')->value());

        // Turning a join mode off stays possible after a downgrade; turning one on does not.
        abort_unless($mode === null || Feature::active(KnownFeatures::DomainJoin->value), 404);

        $action->handle(
            $domain,
            $user,
            $mode,
            $request->filled('join_role') ? $request->string('join_role')->value() : null,
        );

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('ui.domain_join.saved'),
        ]);

        return to_route('organization-domain.index');
    }

    public function destroy(OrganizationDomain $domain, RemoveOrganizationDomain $action): RedirectResponse
    {
        Gate::authorize('delete', $domain);

        $action->handle($domain);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('ui.organization_domains.removed'),
        ]);

        return to_route('organization-domain.index');
    }
}
