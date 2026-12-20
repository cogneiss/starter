<?php

declare(strict_types=1);

use App\Models\AiCreditReservation;
use App\Models\Organization;
use App\Models\User;
use App\Support\OrganizationContext;
use Illuminate\Support\Facades\Gate;

it('lets a member read a reservation of the bound organization', function (): void {
    $organization = Organization::factory()->create();
    $user = User::factory()->forOrganization($organization, 'Member')->create();
    $reservation = AiCreditReservation::factory()->create(['organization_id' => $organization->id]);

    resolve(OrganizationContext::class)->runAs($organization, function () use ($user, $reservation): void {
        expect(Gate::forUser($user)->allows('viewAny', AiCreditReservation::class))->toBeTrue()
            ->and(Gate::forUser($user)->allows('view', $reservation))->toBeTrue();
    });
});

it('refuses a reservation of another organization and an unbound user', function (): void {
    $organization = Organization::factory()->create();
    $user = User::factory()->forOrganization($organization)->create();
    $foreign = AiCreditReservation::factory()->create();

    resolve(OrganizationContext::class)->runAs($organization, function () use ($user, $foreign): void {
        expect(Gate::forUser($user)->allows('view', $foreign))->toBeFalse();
    });

    expect(Gate::forUser($user)->allows('viewAny', AiCreditReservation::class))->toBeFalse();
});
