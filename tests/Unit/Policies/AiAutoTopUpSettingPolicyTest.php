<?php

declare(strict_types=1);

use App\Models\AiAutoTopUpSetting;
use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use App\Support\OrganizationContext;
use Illuminate\Support\Facades\Gate;

it('lets a member with billing.manage read the records of their own organization', function (): void {
    $organization = Organization::factory()->create();
    $user = User::factory()->forOrganization($organization, 'Member')->create();
    $record = AiAutoTopUpSetting::factory()->create(['organization_id' => $organization->id]);

    resolve(OrganizationContext::class)->runAs($organization, function () use ($organization, $user, $record): void {
        Role::query()
            ->where('organization_id', $organization->id)
            ->where('name', 'Member')
            ->sole()
            ->syncPermissions(['billing.manage']);

        expect(Gate::forUser($user)->allows('viewAny', AiAutoTopUpSetting::class))->toBeTrue()
            ->and(Gate::forUser($user)->allows('view', $record))->toBeTrue();
    });
});

it('refuses a member without billing.manage', function (): void {
    $organization = Organization::factory()->create();
    $user = User::factory()->forOrganization($organization, 'Member')->create();
    $record = AiAutoTopUpSetting::factory()->create(['organization_id' => $organization->id]);

    resolve(OrganizationContext::class)->runAs($organization, function () use ($user, $record): void {
        expect(Gate::forUser($user)->allows('viewAny', AiAutoTopUpSetting::class))->toBeFalse()
            ->and(Gate::forUser($user)->allows('view', $record))->toBeFalse();
    });
});

it('refuses a record that belongs to another organization', function (): void {
    $organization = Organization::factory()->create();
    $user = User::factory()->forOrganization($organization)->create();
    $record = AiAutoTopUpSetting::factory()->create();

    resolve(OrganizationContext::class)->runAs($organization, function () use ($user, $record): void {
        expect(Gate::forUser($user)->allows('view', $record))->toBeFalse();
    });
});

it('refuses a user with no organization bound', function (): void {
    $organization = Organization::factory()->create();
    $user = User::factory()->forOrganization($organization)->create();

    expect(Gate::forUser($user)->allows('viewAny', AiAutoTopUpSetting::class))->toBeFalse();
});
