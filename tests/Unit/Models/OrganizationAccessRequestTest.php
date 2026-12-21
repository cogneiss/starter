<?php

declare(strict_types=1);

use App\Enums\AccessRequestStatus;
use App\Models\Organization;
use App\Models\OrganizationAccessRequest;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;

it('is pending until it is decided', function (): void {
    expect(OrganizationAccessRequest::factory()->make()->isPending())->toBeTrue()
        ->and(OrganizationAccessRequest::factory()->status(AccessRequestStatus::Approved)->make()->isPending())->toBeFalse();
});

it('belongs to a person, an organization and optionally a decider', function (): void {
    $decider = User::factory()->create();
    $request = OrganizationAccessRequest::factory()->create([
        'status' => AccessRequestStatus::Approved,
        'decided_by_id' => $decider->id,
        'decided_at' => now(),
    ]);

    expect($request->user)->toBeInstanceOf(User::class)
        ->and($request->decidedBy?->is($decider))->toBeTrue()
        ->and($request->domain)->toBeNull()
        ->and($request->decided_at)->not->toBeNull();
});

it('allows one pending request per person and organization, but any number once decided', function (): void {
    $organization = Organization::factory()->create();
    $user = User::factory()->create();

    OrganizationAccessRequest::factory()->status(AccessRequestStatus::Rejected)->create(['organization_id' => $organization->id, 'user_id' => $user->id]);
    OrganizationAccessRequest::factory()->status(AccessRequestStatus::Rejected)->create(['organization_id' => $organization->id, 'user_id' => $user->id]);
    OrganizationAccessRequest::factory()->create(['organization_id' => $organization->id, 'user_id' => $user->id]);

    OrganizationAccessRequest::factory()->create(['user_id' => $user->id]);

    expect(fn () => OrganizationAccessRequest::factory()->create(['organization_id' => $organization->id, 'user_id' => $user->id]))
        ->toThrow(UniqueConstraintViolationException::class);
});
