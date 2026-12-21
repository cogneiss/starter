<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\AddOrganizationDomain;
use App\Actions\RemoveOrganizationDomain;
use App\Data\OrganizationDomainData;
use App\Enums\DomainPurpose;
use App\Http\Requests\StoreOrganizationDomainRequest;
use App\Models\Organization;
use App\Models\OrganizationDomain;
use App\Models\User;
use App\Support\OrganizationContext;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final readonly class OrganizationDomainController
{
    public function index(): Response
    {
        Gate::authorize('viewAny', OrganizationDomain::class);

        return Inertia::render('organization-domain/index', [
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

        $action->handle($organization, $user, $request->string('domain')->value(), DomainPurpose::from($request->string('purpose')->value()));

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('ui.organization_domains.added'),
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
