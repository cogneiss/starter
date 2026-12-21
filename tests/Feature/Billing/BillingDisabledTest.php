<?php

declare(strict_types=1);

use App\Actions\ArchiveOrganization;
use App\Actions\RestoreOrganization;
use App\Jobs\SyncOrganizationSubscription;
use App\Models\Organization;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Laravel\Cashier\Cashier;
use Tests\Support\FakeBillingGateway;
use Tests\Support\StripePayloads;

it('answers 404 on the webhook route without a signing secret, signed or not', function (): void {
    config(['cashier.secret' => 'sk_test_offline', 'cashier.webhook.secret' => null]);
    $event = StripePayloads::event('customer.subscription.created', StripePayloads::subscription('cus_one'));

    test()->call('POST', route('billing.webhook'), content: json_encode($event, JSON_THROW_ON_ERROR))->assertNotFound();

    config(['cashier.webhook.secret' => '']);

    test()->call('POST', route('billing.webhook'), server: [
        'HTTP_STRIPE_SIGNATURE' => StripePayloads::headers($event)['Stripe-Signature'],
    ], content: json_encode($event, JSON_THROW_ON_ERROR))->assertNotFound();
});

it('answers 404 without an API key even when a secret is set', function (): void {
    config(['cashier.secret' => null, 'cashier.webhook.secret' => StripePayloads::SECRET]);

    test()->call('POST', route('billing.webhook'), content: '{}')->assertNotFound();
});

it('queues no Stripe sync and calls Stripe for nobody when the keys are blank', function (): void {
    config(['cashier.secret' => null]);
    Queue::fake();
    $gateway = FakeBillingGateway::bind();
    $organization = Organization::factory()->create(['stripe_id' => 'cus_one']);

    resolve(ArchiveOrganization::class)->handle($organization);
    resolve(RestoreOrganization::class)->handle($organization);
    $organization->forceFill(['deleted_at' => now()->subYear()])->save();
    $this->artisan('organizations:purge-archived')->assertSuccessful();

    Queue::assertNotPushed(SyncOrganizationSubscription::class);
    expect($gateway->calls)->toBe([]);
});

it('makes no Stripe call for an organization that has no customer', function (): void {
    config(['cashier.secret' => 'sk_test_offline']);
    Queue::fake();
    $gateway = FakeBillingGateway::bind();
    $organization = Organization::factory()->create();

    resolve(ArchiveOrganization::class)->handle($organization);

    Queue::assertNotPushed(SyncOrganizationSubscription::class);
    expect($gateway->calls)->toBe([])->and($organization->billsThroughStripe())->toBeFalse();
});

it('tells Stripe when a billed organization is archived, restored and purged', function (): void {
    config(['cashier.secret' => 'sk_test_offline']);
    $gateway = FakeBillingGateway::bind();
    $organization = Organization::factory()->create(['stripe_id' => 'cus_one']);

    resolve(ArchiveOrganization::class)->handle($organization);
    expect($organization->refresh()->trashed())->toBeTrue()->and($gateway->methods())->toBe(['cancelAtPeriodEnd']);

    resolve(RestoreOrganization::class)->handle($organization);
    expect($gateway->methods())->toBe(['cancelAtPeriodEnd', 'resume']);

    $organization->forceFill(['deleted_at' => now()->subYear()])->save();
    $this->artisan('organizations:purge-archived')->assertSuccessful();

    expect($gateway->methods())->toBe(['cancelAtPeriodEnd', 'resume', 'cancelNow'])
        ->and(Organization::withTrashed()->find($organization->id))->toBeNull();
});

it('queues the lifecycle job after the commit', function (): void {
    config(['cashier.secret' => 'sk_test_offline']);
    Queue::fake();
    $organization = Organization::factory()->create(['stripe_id' => 'cus_one']);

    resolve(ArchiveOrganization::class)->handle($organization);

    Queue::assertPushed(SyncOrganizationSubscription::class, fn (SyncOrganizationSubscription $job): bool => $job->afterCommit === true);
});

it('uses the owner email and the organization name for Stripe', function (): void {
    $organization = Organization::factory()->create(['name' => 'Acme']);

    expect($organization->stripeName())->toBe('Acme')->and($organization->stripeEmail())->toBeNull();

    $member = User::factory()->forOrganization($organization)->create();

    expect($organization->stripeEmail())->toBe($member->email);
});

it('keeps Cashier on the organization and subscription models', function (): void {
    expect(Cashier::$customerModel)->toBe(Organization::class)
        ->and(Cashier::$subscriptionModel)->toBe(Subscription::class);
});
