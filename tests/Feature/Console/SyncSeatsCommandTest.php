<?php

declare(strict_types=1);

use App\Contracts\SeatSync;
use App\Models\Organization;
use App\Models\Subscription;
use App\Models\User;
use Tests\Support\FakeBillingGateway;

it('does nothing while billing is disabled', function (): void {
    $this->artisan('billing:sync-seats')->expectsOutputToContain('not enabled')->assertSuccessful();
});

it('reconciles every subscribed organization and skips the rest', function (): void {
    config(['billing.enabled' => true]);
    $gateway = FakeBillingGateway::bind();

    $stale = Organization::factory()->create();
    User::factory()->count(2)->forOrganization($stale)->create();
    Subscription::factory()->create(['organization_id' => $stale->id, 'quantity' => 1]);
    $current = Organization::factory()->create();
    User::factory()->forOrganization($current)->create();
    Subscription::factory()->create(['organization_id' => $current->id, 'quantity' => 1]);
    $unsubscribed = Organization::factory()->create();
    User::factory()->forOrganization($unsubscribed)->create();

    $this->artisan('billing:sync-seats')->expectsOutputToContain('Checked 2 organization(s); 0 failed.')->assertSuccessful();

    expect($gateway->calls)->toBe([['updateQuantity', $stale->id, 2]]);
});

it('keeps going and fails when one organization errors', function (): void {
    config(['billing.enabled' => true]);
    $broken = Organization::factory()->create();
    Subscription::factory()->create(['organization_id' => $broken->id]);
    $fine = Organization::factory()->create();
    Subscription::factory()->create(['organization_id' => $fine->id]);
    $seen = [];

    app()->instance(SeatSync::class, new class($broken->id, $seen) implements SeatSync
    {
        public function __construct(private readonly string $brokenId, public array &$seen) {}

        public function sync(Organization $organization): void
        {
            $this->seen[] = $organization->id;

            throw_if($organization->id === $this->brokenId, RuntimeException::class, 'stripe down');
        }
    });

    $this->artisan('billing:sync-seats')->expectsOutputToContain('1 failed')->assertFailed();

    expect($seen)->toHaveCount(2);
});
