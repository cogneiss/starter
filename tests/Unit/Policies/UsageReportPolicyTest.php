<?php

declare(strict_types=1);

use App\Models\Organization;
use App\Models\Role;
use App\Models\UsageReport;
use App\Models\User;
use App\Support\OrganizationContext;
use Illuminate\Support\Facades\Gate;

it('lets a member with billing.manage read the usage reports of their own organization', function (): void {
    $organization = Organization::factory()->create();
    $user = User::factory()->forOrganization($organization, 'Member')->create();
    $report = UsageReport::factory()->create(['organization_id' => $organization->id]);

    resolve(OrganizationContext::class)->runAs($organization, function () use ($organization, $user, $report): void {
        Role::query()
            ->where('organization_id', $organization->id)
            ->where('name', 'Member')
            ->sole()
            ->syncPermissions(['billing.manage']);

        expect(Gate::forUser($user)->allows('viewAny', UsageReport::class))->toBeTrue()
            ->and(Gate::forUser($user)->allows('view', $report))->toBeTrue();
    });
});

it('refuses a member without billing.manage', function (): void {
    $organization = Organization::factory()->create();
    $user = User::factory()->forOrganization($organization, 'Member')->create();
    $report = UsageReport::factory()->create(['organization_id' => $organization->id]);

    resolve(OrganizationContext::class)->runAs($organization, function () use ($user, $report): void {
        expect(Gate::forUser($user)->allows('viewAny', UsageReport::class))->toBeFalse()
            ->and(Gate::forUser($user)->allows('view', $report))->toBeFalse();
    });
});

it('refuses a usage report that belongs to another organization', function (): void {
    $organization = Organization::factory()->create();
    $user = User::factory()->forOrganization($organization)->create();
    $report = UsageReport::factory()->create();

    resolve(OrganizationContext::class)->runAs($organization, function () use ($user, $report): void {
        expect(Gate::forUser($user)->allows('view', $report))->toBeFalse();
    });
});

it('refuses a user with no organization bound', function (): void {
    $organization = Organization::factory()->create();
    $user = User::factory()->forOrganization($organization)->create();

    expect(Gate::forUser($user)->allows('viewAny', UsageReport::class))->toBeFalse();
});
