<?php

declare(strict_types=1);

use App\Enums\AiAutoTopUpStatus;
use App\Enums\AutoTopUpCharge;
use App\Jobs\TopUpAiCredit;
use App\Models\AiAutoTopUp;
use App\Models\AiAutoTopUpSetting;
use App\Models\AiCreditLedgerEntry;
use App\Models\Organization;
use App\Models\Subscription;
use App\Models\User;
use App\Support\OrganizationContext;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\Attributes\UniqueFor;
use Illuminate\Support\Facades\Queue;
use Tests\Support\FakeBillingGateway;

beforeEach(function (): void {
    config([
        'billing.enabled' => true,
        'billing.auto_top_up.enabled' => true,
        'cashier.secret' => 'sk_test_offline',
        'billing.credit_packs.small.stripe_price' => 'price_pack_s',
    ]);
});

function sweepOrganization(bool $enabled, bool $pending = false): Organization
{
    $organization = Organization::factory()->create(['personal' => false, 'stripe_id' => 'cus_'.fake()->unique()->lexify('??????')]);
    $consenter = User::factory()->forOrganization($organization)->create();
    AiAutoTopUpSetting::factory()->create(['organization_id' => $organization->id, 'consented_by_id' => $consenter->id, 'enabled' => $enabled]);
    Subscription::factory()->for($organization)->create(['stripe_status' => 'active']);

    if ($pending) {
        AiAutoTopUp::factory()->create(['organization_id' => $organization->id, 'status' => AiAutoTopUpStatus::Pending]);
    }

    return $organization;
}

function sweepBalance(Organization $organization): int
{
    return OrganizationContext::run($organization, fn (): int => AiCreditLedgerEntry::balanceMicros());
}

it('says so and queues nothing while the platform switch is off', function (): void {
    Queue::fake();
    sweepOrganization(true);
    config(['billing.auto_top_up.enabled' => false]);

    $this->artisan('billing:auto-top-up')->expectsOutputToContain('not enabled')->assertSuccessful();

    Queue::assertNothingPushed();
});

it('says so and queues nothing while billing is off', function (): void {
    Queue::fake();
    sweepOrganization(true);
    config(['billing.enabled' => false]);

    $this->artisan('billing:auto-top-up')->assertSuccessful();

    Queue::assertNothingPushed();
});

it('queues one run for each organization with the setting on or a pending row, and none for others', function (): void {
    Queue::fake();
    $on = sweepOrganization(true);
    $pending = sweepOrganization(false, pending: true);
    $off = sweepOrganization(false);
    Organization::factory()->create(['personal' => false]);

    $this->artisan('billing:auto-top-up')->expectsOutputToContain('Queued 2 automatic top-up run(s).')->assertSuccessful();

    Queue::assertPushed(TopUpAiCredit::class, 2);
    Queue::assertPushed(TopUpAiCredit::class, fn (TopUpAiCredit $job): bool => $job->organizationId() === $on->id);
    Queue::assertPushed(TopUpAiCredit::class, fn (TopUpAiCredit $job): bool => $job->organizationId() === $pending->id);
    Queue::assertNotPushed(TopUpAiCredit::class, fn (TopUpAiCredit $job): bool => $job->organizationId() === $off->id);
});

it('runs in the context of its organization and calls the action once', function (): void {
    $gateway = FakeBillingGateway::bind();
    $organization = sweepOrganization(true);

    dispatch_sync(new TopUpAiCredit($organization->id));

    expect($gateway->methods())->toBe(['createCreditInvoice', 'finalizeCreditInvoice', 'payInvoice'])
        ->and($gateway->calls[0][1])->toBe($organization->id)
        ->and(sweepBalance($organization))->toBe(10_000_000)
        ->and(resolve(OrganizationContext::class)->has())->toBeFalse();
});

it('does not fail the job when the payment is refused', function (): void {
    $gateway = FakeBillingGateway::bind();
    $gateway->charge = AutoTopUpCharge::Refused;

    $organization = sweepOrganization(true);

    dispatch_sync(new TopUpAiCredit($organization->id));

    expect(AiAutoTopUpSetting::withoutOrganizationScope()->where('organization_id', $organization->id)->sole()->enabled)->toBeFalse();
});

it('fails the job when the outcome of a Stripe call is unknown', function (): void {
    $gateway = FakeBillingGateway::bind();
    $gateway->payFails = new RuntimeException('connection reset');

    $organization = sweepOrganization(true);

    expect(fn () => dispatch_sync(new TopUpAiCredit($organization->id)))->toThrow(RuntimeException::class);

    expect(AiAutoTopUp::withoutOrganizationScope()->where('organization_id', $organization->id)->sole()->status)->toBe(AiAutoTopUpStatus::Pending);
});

it('is unique per organization for a finite time and tries once', function (): void {
    $job = new TopUpAiCredit('org-1');

    expect($job)->toBeInstanceOf(ShouldBeUnique::class)
        ->and($job->uniqueId())->toBe('org-1')
        ->and(new ReflectionClass($job)->getAttributes(UniqueFor::class)[0]->newInstance()->uniqueFor)->toBe(600)
        ->and(new ReflectionClass($job)->getAttributes(Tries::class)[0]->newInstance()->tries)->toBe(1);
});

it('is scheduled every five minutes without overlapping', function (): void {
    $event = collect(resolve(Schedule::class)->events())
        ->first(fn ($event): bool => str_contains((string) $event->command, 'billing:auto-top-up'));

    expect($event->expression)->toBe('*/5 * * * *')->and($event->withoutOverlapping)->toBeTrue();
});
