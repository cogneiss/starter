<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\RestoreOrganization;
use App\Data\ArchivedOrganizationData;
use App\Enums\MembershipStatus;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final readonly class ArchivedOrganizationController
{
    public function index(#[CurrentUser] User $user): Response
    {
        $retention = $this->retentionDays();

        $organizations = $this->restorable($user)
            ->latest('deleted_at')
            ->get()
            ->filter(fn (Organization $organization): bool => Gate::forUser($user)->allows('restore', $organization))
            ->map(fn (Organization $organization): ArchivedOrganizationData => ArchivedOrganizationData::fromModel($organization, $retention))
            ->values()
            ->all();

        return Inertia::render('organization/archived', ['organizations' => $organizations]);
    }

    public function update(string $organization, #[CurrentUser] User $user, RestoreOrganization $action): RedirectResponse
    {
        $archived = $this->restorable($user)->whereKey($organization)->firstOrFail();

        Gate::authorize('restore', $archived);

        $action->handle($archived);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Organization restored.'),
        ]);

        return to_route('organization-archived.index');
    }

    /**
     * Archived organizations the user actively belongs to and that are still
     * inside the retention window. Archived rows sit outside the default
     * soft-delete scope, and the organization model has no tenant scope, so
     * this reads them with onlyTrashed and narrows to the caller's memberships
     * here: a foreign or expired id is simply absent, which is a 404.
     *
     * @return Builder<Organization>
     */
    private function restorable(User $user): Builder
    {
        return Organization::onlyTrashed()
            ->where('deleted_at', '>', now()->subDays($this->retentionDays()))
            ->whereHas('memberships', fn (Builder $memberships): Builder => $memberships
                ->where('user_id', $user->id)
                ->where('status', MembershipStatus::Active));
    }

    private function retentionDays(): int
    {
        return config()->integer('organizations.archive_retention_days');
    }
}
