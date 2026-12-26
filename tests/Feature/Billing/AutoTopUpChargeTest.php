<?php

declare(strict_types=1);

use App\Actions\GrantAiCredits;
use App\Actions\RunAiAutoTopUp;
use App\Billing\BillingGateway;
use App\Billing\CashierBillingGateway;
use App\Data\BillingAutoTopUpData;
use App\Enums\AiAutoTopUpStatus;
use App\Enums\AiAutoTopUpStop;
use App\Enums\AutoTopUpCharge;
use App\Enums\MembershipStatus;
use App\Models\Activity;
use App\Models\AiAutoTopUp;
use App\Models\AiAutoTopUpSetting;
use App\Models\AiCreditLedgerEntry;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\Role;
use App\Models\Subscription;
use App\Models\User;
use App\Notifications\PaymentFailedNotification;
use App\Support\OrganizationContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Stripe\Exception\ApiErrorException;
use Tests\Support\FakeBillingGateway;
use Tests\Support\FakeStripeHttpClient;
use Tests\Support\StripePayloads;

beforeEach(function (): void {
    config([
        'billing.enabled' => true,
        'billing.auto_top_up.enabled' => true,
        'cashier.secret' => 'sk_test_offline',
        'cashier.webhook.secret' => StripePayloads::SECRET,
        'cashier.webhook.tolerance' => 300,
        'billing.credit_packs.small.stripe_price' => 'price_pack_s',
        'billing.plans.pro.stripe_prices' => ['monthly' => 'price_pro_m', 'yearly' => 'price_pro_y'],
        'billing.plans.pro.ai_credit_micros' => ['monthly' => 20_000_000, 'yearly' => 240_000_000],
    ]);

    Notification::fake();
    $this->gateway = FakeBillingGateway::bind();
    $this->organization = Organization::factory()->create(['personal' => false, 'stripe_id' => 'cus_auto']);
    $this->owner = User::factory()->forOrganization($this->organization)->create();
    $this->consenter = User::factory()->forOrganization($this->organization)->create();
    $this->setting = AiAutoTopUpSetting::factory()->create([
        'organization_id' => $this->organization->id,
        'consented_by_id' => $this->consenter->id,
        'enabled' => true,
        'pack' => 'small',
        'threshold_micros' => 5_000_000,
        'monthly_limit' => 3,
    ]);

    Subscription::factory()->for($this->organization)->create(['stripe_status' => 'active', 'created_at' => now()->subMonth()]);

    topUpSetBalance($this->organization, 0);
});

function topUpSetBalance(Organization $organization, int $micros): void
{
    $current = OrganizationContext::run($organization, fn (): int => AiCreditLedgerEntry::balanceMicros());

    if ($micros !== $current) {
        AiCreditLedgerEntry::post($organization, $micros - $current, 'test');
    }
}

function topUpBalance(Organization $organization): int
{
    return OrganizationContext::run($organization, fn (): int => AiCreditLedgerEntry::balanceMicros());
}

function topUpGrants(Organization $organization): int
{
    return OrganizationContext::run($organization, fn (): int => AiCreditLedgerEntry::query()->where('reason', 'like', 'auto_top_up:%')->count());
}

/**
 * @return list<AiAutoTopUp>
 */
function topUpRows(Organization $organization): array
{
    return AiAutoTopUp::withoutOrganizationScope()->where('organization_id', $organization->id)->oldest()->get()->all();
}

function topUpRun(?DateTimeInterface $now = null): void
{
    resolve(RunAiAutoTopUp::class)->handle(test()->organization, $now instanceof DateTimeInterface ? CarbonImmutable::instance($now) : null);
}

/**
 * @param  array<string, mixed>  $attributes
 */
function topUpRow(array $attributes = []): AiAutoTopUp
{
    return AiAutoTopUp::factory()->create([
        'organization_id' => test()->organization->id,
        'credit_micros' => 10_000_000,
        ...$attributes,
    ]);
}

/**
 * @param  array<string, mixed>  $object
 */
function postTopUpEvent(string $type, array $object, ?string $eventId = null): TestResponse
{
    $event = StripePayloads::event($type, $object, $eventId);

    return test()->call(
        'POST',
        route('billing.webhook'),
        server: collect(StripePayloads::headers($event))->mapWithKeys(fn (string $value, string $name): array => ['HTTP_'.mb_strtoupper(str_replace('-', '_', $name)) => $value])->all(),
        content: json_encode($event, JSON_THROW_ON_ERROR),
    );
}

/**
 * @return array<string, mixed>
 */
function topUpInvoice(string $rowId, string $id = 'in_top', string $price = 'price_pack_s'): array
{
    return [...StripePayloads::invoice('cus_auto', $id, $price, 'manual'), 'metadata' => ['auto_top_up' => $rowId]];
}

/**
 * What holds after every scenario: a row is paid under one key and an invoice
 * by one row, credit exists for exactly the invoices Stripe collected, and each
 * stop has one audit entry and one mail to an owner.
 */
function assertTopUpInvariants(int $stops = 0): void
{
    $pays = array_column(array_filter(test()->gateway->calls, fn (array $call): bool => $call[0] === 'payInvoice'), 2);
    $credited = OrganizationContext::run(test()->organization, fn (): array => AiCreditLedgerEntry::query()
        ->where('reason', 'like', 'auto_top_up:%')->orderBy('external_reference')->pluck('external_reference')->all());
    $audited = Activity::withoutOrganizationScope()->where('organization_id', test()->organization->id)->where('event', 'billing_auto_top_up_stopped')->count();

    expect(count(array_unique($pays, SORT_REGULAR)))->toBe(count(array_unique(array_column($pays, 1))))
        ->and($credited)->toEqualCanonicalizing(test()->gateway->paidInvoices)
        ->and($audited)->toBe($stops);

    Notification::assertSentToTimes(test()->owner, PaymentFailedNotification::class, $stops);
}

it('buys the pack once for a low balance and credits it once', function (): void {
    topUpRun();
    topUpRun();

    [$row] = topUpRows($this->organization);

    expect($this->gateway->methods())->toBe(['createCreditInvoice', 'finalizeCreditInvoice', 'payInvoice'])
        ->and($this->gateway->calls[0][2])->toBe([['auto_top_up' => $row->id, 'credit_pack' => 'small'], $row->id])
        ->and($this->gateway->calls[1][2])->toBe(['in_fake', 'price_pack_s', $row->id])
        ->and($this->gateway->calls[2][2])->toBe(['in_fake', $row->id])
        ->and(topUpRows($this->organization))->toHaveCount(1)
        ->and($row->status)->toBe(AiAutoTopUpStatus::Succeeded)
        ->and($row->stripe_invoice_id)->toBe('in_fake')
        ->and($row->credit_micros)->toBe(10_000_000)
        ->and($row->attempted_at)->not->toBeNull()
        ->and($row->settled_at)->not->toBeNull()
        ->and(topUpBalance($this->organization))->toBe(10_000_000)
        ->and(topUpGrants($this->organization))->toBe(1);
});

it('claims nothing when a condition fails', function (Closure $arrange): void {
    $arrange($this);
    $before = count(topUpRows($this->organization));

    topUpRun();

    expect($this->gateway->calls)->toBe([])
        ->and(topUpRows($this->organization))->toHaveCount($before);
})->with([
    'balance at the threshold' => [fn () => topUpSetBalance(test()->organization, 5_000_000)],
    'limit reached' => [function (): void {
        foreach (range(1, 3) as $ignored) {
            topUpRow(['status' => AiAutoTopUpStatus::Failed]);
        }
    }],
    'setting off' => [fn () => test()->setting->forceFill(['enabled' => false])->save()],
    'platform switch off' => [fn () => config(['billing.auto_top_up.enabled' => false])],
    'billing off' => [fn () => config(['billing.enabled' => false])],
    'no setting' => [fn () => test()->setting->delete()],
    'grace' => [fn () => Subscription::factory()->for(test()->organization)->create(['stripe_status' => 'past_due'])],
    'restricted' => [fn () => Subscription::factory()->for(test()->organization)->create(['stripe_status' => 'unpaid'])],
    'archived' => [fn () => test()->organization->delete()],
]);

it('counts attempts per calendar month, failed ones too', function (): void {
    foreach (range(1, 3) as $ignored) {
        topUpRow(['status' => AiAutoTopUpStatus::Failed, 'created_at' => now()->utc()->startOfMonth()->subDay()]);
    }

    topUpRun();

    expect(topUpRows($this->organization))->toHaveCount(4)
        ->and(topUpGrants($this->organization))->toBe(1);
});

it('stops with a refusal, voids the invoice and switches the setting off', function (): void {
    $this->gateway->charge = AutoTopUpCharge::Refused;

    topUpRun();
    topUpRun();

    [$row] = topUpRows($this->organization);
    $entry = Activity::withoutOrganizationScope()->where('organization_id', $this->organization->id)->where('event', 'billing_auto_top_up_stopped')->sole();

    expect($this->gateway->methods())->toBe(['createCreditInvoice', 'finalizeCreditInvoice', 'payInvoice', 'voidInvoice'])
        ->and($this->gateway->calls[3][2])->toBe(['in_fake', $row->id])
        ->and($row->status)->toBe(AiAutoTopUpStatus::Failed)
        ->and($row->failure_reason)->toBe(AiAutoTopUpStop::PaymentRefused)
        ->and($this->setting->fresh()->enabled)->toBeFalse()
        ->and($this->setting->fresh()->disabled_reason)->toBe(AiAutoTopUpStop::PaymentRefused)
        ->and($entry->causer_id)->toBeNull()
        ->and($entry->properties['after'])->toBe(['enabled' => false, 'disabled_reason' => 'payment_refused'])
        ->and(topUpBalance($this->organization))->toBe(0);
});

it('credits instead when a refused invoice turns out to be paid', function (): void {
    $this->gateway->charge = AutoTopUpCharge::Refused;
    $this->gateway->voided = false;

    topUpRun();

    expect(topUpRows($this->organization)[0]->status)->toBe(AiAutoTopUpStatus::Succeeded)
        ->and(topUpGrants($this->organization))->toBe(1)
        ->and($this->setting->fresh()->enabled)->toBeTrue();
});

it('creates no invoice and stops when there is no card', function (): void {
    $this->gateway->creditInvoiceId = null;

    topUpRun();

    expect($this->gateway->methods())->toBe(['createCreditInvoice'])
        ->and(topUpRows($this->organization)[0]->failure_reason)->toBe(AiAutoTopUpStop::CardMissing)
        ->and($this->setting->fresh()->disabled_reason)->toBe(AiAutoTopUpStop::CardMissing);
});

it('stops without a Stripe call when the pack is no longer for sale', function (): void {
    config(['billing.credit_packs.small.stripe_price' => null]);

    topUpRun();

    expect($this->gateway->calls)->toBe([])
        ->and(topUpRows($this->organization))->toBe([])
        ->and($this->setting->fresh()->disabled_reason)->toBe(AiAutoTopUpStop::PackUnavailable);
});

it('fails a pending row whose pack was withdrawn before the invoice', function (): void {
    topUpRow(['status' => AiAutoTopUpStatus::Pending]);
    config(['billing.credit_packs.small.stripe_price' => null]);

    topUpRun();

    expect($this->gateway->calls)->toBe([])
        ->and(topUpRows($this->organization)[0]->failure_reason)->toBe(AiAutoTopUpStop::PackUnavailable);
});

it('leaves the row pending while Stripe is still processing, and does not charge again', function (): void {
    $this->gateway->charge = AutoTopUpCharge::Processing;

    topUpRun();
    topUpRun();

    expect($this->gateway->methods())->toBe(['createCreditInvoice', 'finalizeCreditInvoice', 'payInvoice', 'finalizeCreditInvoice', 'payInvoice'])
        ->and(topUpRows($this->organization))->toHaveCount(1)
        ->and(topUpRows($this->organization)[0]->status)->toBe(AiAutoTopUpStatus::Pending)
        ->and(topUpBalance($this->organization))->toBe(0);
});

it('reuses the row and the keys after a crash following the invoice, and charges once', function (): void {
    $this->gateway->payFails = new RuntimeException('connection reset');

    expect(fn () => topUpRun())->toThrow(RuntimeException::class);

    [$row] = topUpRows($this->organization);

    expect($row->status)->toBe(AiAutoTopUpStatus::Pending)
        ->and($row->stripe_invoice_id)->toBe('in_fake');

    topUpRun();

    expect($this->gateway->methods())->toBe(['createCreditInvoice', 'finalizeCreditInvoice', 'payInvoice', 'finalizeCreditInvoice', 'payInvoice'])
        ->and(array_column($this->gateway->calls, 2)[2])->toBe(['in_fake', $row->id])
        ->and(array_column($this->gateway->calls, 2)[4])->toBe(['in_fake', $row->id])
        ->and(topUpRows($this->organization))->toHaveCount(1)
        ->and(topUpRows($this->organization)[0]->status)->toBe(AiAutoTopUpStatus::Succeeded)
        ->and(topUpGrants($this->organization))->toBe(1)
        ->and(topUpBalance($this->organization))->toBe(10_000_000);
});

it('sends the same invoice key again after a crash during the create', function (): void {
    $this->gateway->createFails = new RuntimeException('timeout');

    expect(fn () => topUpRun())->toThrow(RuntimeException::class);

    topUpRun();

    [$row] = topUpRows($this->organization);

    expect($this->gateway->methods())->toBe(['createCreditInvoice', 'createCreditInvoice', 'finalizeCreditInvoice', 'payInvoice'])
        ->and($this->gateway->calls[0][2][1])->toBe($row->id)
        ->and($this->gateway->calls[1][2][1])->toBe($row->id)
        ->and(topUpRows($this->organization))->toHaveCount(1)
        ->and(topUpGrants($this->organization))->toBe(1);
});

it('grants once when the run crashed after the credit but before marking the row', function (): void {
    $row = topUpRow(['status' => AiAutoTopUpStatus::Pending, 'stripe_invoice_id' => 'in_done', 'attempted_at' => now()]);
    resolve(GrantAiCredits::class)->handle($this->organization, 10_000_000, 'auto_top_up:small', null, 'in_done');
    $this->gateway->voided = false;

    topUpRun();

    expect($row->fresh()->status)->toBe(AiAutoTopUpStatus::Succeeded)
        ->and(topUpGrants($this->organization))->toBe(1)
        ->and(topUpBalance($this->organization))->toBe(10_000_000);
});

it('credits once whether the webhook comes before the run, after it or twice', function (): void {
    $this->gateway->charge = AutoTopUpCharge::Processing;

    topUpRun();

    [$row] = topUpRows($this->organization);
    $invoice = topUpInvoice($row->id, 'in_fake');

    postTopUpEvent('invoice.payment_succeeded', $invoice, 'evt_a')->assertOk();
    postTopUpEvent('invoice.payment_succeeded', $invoice, 'evt_b')->assertOk();

    $this->gateway->charge = AutoTopUpCharge::Paid;
    topUpRun();

    expect(topUpRows($this->organization)[0]->status)->toBe(AiAutoTopUpStatus::Succeeded)
        ->and(topUpGrants($this->organization))->toBe(1)
        ->and(topUpBalance($this->organization))->toBe(10_000_000);
});

it('credits once when the webhook arrives before the run resumes the row', function (): void {
    $row = topUpRow(['status' => AiAutoTopUpStatus::Pending, 'stripe_invoice_id' => 'in_early', 'attempted_at' => now()]);

    postTopUpEvent('invoice.payment_succeeded', topUpInvoice($row->id, 'in_early'))->assertOk();
    topUpRun();

    expect($row->fresh()->status)->toBe(AiAutoTopUpStatus::Succeeded)
        ->and(topUpGrants($this->organization))->toBe(1)
        ->and($this->gateway->methods())->toBe([]);
});

it('credits a late payment on a row already marked failed', function (): void {
    $row = topUpRow(['status' => AiAutoTopUpStatus::Failed, 'failure_reason' => AiAutoTopUpStop::Unconfirmed, 'stripe_invoice_id' => 'in_late', 'attempted_at' => now()->subDays(2), 'settled_at' => now()->subDay()]);

    postTopUpEvent('invoice.payment_succeeded', topUpInvoice($row->id, 'in_late'))->assertOk();

    expect($row->fresh()->status)->toBe(AiAutoTopUpStatus::Succeeded)
        ->and($row->fresh()->failure_reason)->toBeNull()
        ->and(topUpBalance($this->organization))->toBe(10_000_000);
});

it('credits nothing for a row of another organization, an unknown row or a bad id', function (string $which): void {
    $other = Organization::factory()->create(['personal' => false]);
    $foreign = AiAutoTopUp::factory()->create(['organization_id' => $other->id, 'status' => AiAutoTopUpStatus::Pending]);
    $id = match ($which) {
        'foreign' => $foreign->id,
        'unknown' => (string) Str::uuid(),
        default => 'not-a-uuid',
    };

    postTopUpEvent('invoice.payment_succeeded', topUpInvoice($id, 'in_x'))->assertOk();

    expect(topUpBalance($this->organization))->toBe(0)
        ->and(topUpBalance($other))->toBe(topUpBalance($other))
        ->and($foreign->fresh()->status)->toBe(AiAutoTopUpStatus::Pending);
})->with(['foreign', 'unknown', 'malformed']);

it('ignores an invoice without a top-up row id', function (): void {
    postTopUpEvent('invoice.payment_succeeded', [...StripePayloads::invoice('cus_auto', 'in_plain', 'price_pack_s', 'manual'), 'metadata' => []])->assertOk();

    expect(topUpBalance($this->organization))->toBe(0);
});

it('grants no plan credit for a top-up invoice, so the two do not add up', function (): void {
    $row = topUpRow(['status' => AiAutoTopUpStatus::Pending, 'stripe_invoice_id' => 'in_sum', 'attempted_at' => now()]);

    postTopUpEvent('invoice.payment_succeeded', topUpInvoice($row->id, 'in_sum', 'price_pro_m'))->assertOk();

    expect(topUpBalance($this->organization))->toBe(10_000_000);
});

it('settles an old row from what Stripe says, and sends nothing again', function (): void {
    $row = topUpRow(['status' => AiAutoTopUpStatus::Pending, 'stripe_invoice_id' => 'in_old', 'attempted_at' => now()->subHours(24)]);
    $this->gateway->voided = false;

    topUpRun();

    expect($this->gateway->methods())->toBe(['voidInvoice'])
        ->and($row->fresh()->status)->toBe(AiAutoTopUpStatus::Succeeded)
        ->and(topUpBalance($this->organization))->toBe(10_000_000);
});

it('voids and stops an old open row, and reports it', function (): void {
    Exceptions::fake();
    $row = topUpRow(['status' => AiAutoTopUpStatus::Pending, 'stripe_invoice_id' => 'in_old', 'attempted_at' => now()->subHours(24)]);

    topUpRun();

    expect($this->gateway->methods())->toBe(['voidInvoice'])
        ->and($row->fresh()->status)->toBe(AiAutoTopUpStatus::Failed)
        ->and($row->fresh()->failure_reason)->toBe(AiAutoTopUpStop::Unconfirmed)
        ->and($this->setting->fresh()->disabled_reason)->toBe(AiAutoTopUpStop::Unconfirmed)
        ->and(topUpBalance($this->organization))->toBe(0);

    Exceptions::assertReported(RuntimeException::class);
});

it('stops an old row that never got an invoice, without a Stripe call', function (): void {
    Exceptions::fake();
    $row = topUpRow(['status' => AiAutoTopUpStatus::Pending, 'attempted_at' => now()->subHours(30)]);

    topUpRun();

    expect($this->gateway->calls)->toBe([])
        ->and($row->fresh()->failure_reason)->toBe(AiAutoTopUpStop::Unconfirmed);

    Exceptions::assertReported(RuntimeException::class);
});

it('mails the usual line for a failed invoice, and nothing for a top-up invoice, which the run already mailed', function (): void {
    Notification::fake();
    $owner = User::factory()->forOrganization($this->organization)->create();

    postTopUpEvent('invoice.payment_failed', [...StripePayloads::invoice('cus_auto', 'in_top_f', 'price_pack_s', 'manual'), 'metadata' => ['auto_top_up' => 'row']])->assertOk();

    Notification::assertNothingSent();

    postTopUpEvent('invoice.payment_failed', [...StripePayloads::invoice('cus_auto', 'in_other_f', 'price_pack_s', 'manual'), 'metadata' => []])->assertOk();

    Notification::assertSentTo($owner, PaymentFailedNotification::class, fn (PaymentFailedNotification $notification): bool => $notification->toMail($owner)->introLines[0] === __('ui.billing.payment_failed.line', ['organization' => $this->organization->name]));
});

it('reuses a pending row a concurrent claim committed first, so one low balance is one charge', function (): void {
    $claim = fn (): ?AiAutoTopUp => resolve(OrganizationContext::class)->runAs(
        $this->organization,
        fn (): ?AiAutoTopUp => new ReflectionMethod(RunAiAutoTopUp::class, 'claim')->invoke(resolve(RunAiAutoTopUp::class), $this->organization, now()),
    );

    $first = $claim();
    $second = $claim();

    expect(topUpRows($this->organization))->toHaveCount(1)
        ->and($second?->id)->toBe($first?->id);
});

it('does not create or pay when a resumed row is no longer wanted', function (Closure $arrange): void {
    $row = topUpRow(['status' => AiAutoTopUpStatus::Pending]);
    $arrange($this);

    topUpRun();

    expect($this->gateway->methods())->not->toContain('createCreditInvoice')
        ->and($this->gateway->methods())->not->toContain('payInvoice')
        ->and($row->fresh()->status)->toBe(AiAutoTopUpStatus::Failed)
        ->and($row->fresh()->failure_reason)->toBe(AiAutoTopUpStop::NoLongerDue)
        ->and(topUpGrants($this->organization))->toBe(0);
})->with([
    'setting off' => [fn () => test()->setting->forceFill(['enabled' => false])->save()],
    'platform switch off' => [fn () => config(['billing.auto_top_up.enabled' => false])],
    'billing off' => [fn () => config(['billing.enabled' => false])],
    'restricted' => [fn () => Subscription::factory()->for(test()->organization)->create(['stripe_status' => 'unpaid'])],
    'archived' => [fn () => test()->organization->delete()],
    'balance refilled' => [fn () => topUpSetBalance(test()->organization, 5_000_000)],
    'another pack chosen' => [fn () => test()->setting->forceFill(['pack' => 'large'])->save()],
]);

it('voids the open invoice of a resumed row that is no longer wanted, and keeps the setting as the owner left it', function (): void {
    $row = topUpRow(['status' => AiAutoTopUpStatus::Pending, 'stripe_invoice_id' => 'in_open', 'attempted_at' => now()]);
    $this->setting->forceFill(['enabled' => false])->save();

    topUpRun();

    expect($this->gateway->methods())->toBe(['voidInvoice'])
        ->and($row->fresh()->failure_reason)->toBe(AiAutoTopUpStop::NoLongerDue)
        ->and($this->setting->fresh()->disabled_reason)->toBeNull();
});

it('settles a resumed row that is no longer wanted when its invoice turns out to be paid', function (): void {
    $row = topUpRow(['status' => AiAutoTopUpStatus::Pending, 'stripe_invoice_id' => 'in_paid', 'attempted_at' => now()]);
    $this->setting->forceFill(['enabled' => false])->save();
    $this->gateway->voided = false;

    topUpRun();

    expect($row->fresh()->status)->toBe(AiAutoTopUpStatus::Succeeded)
        ->and(topUpGrants($this->organization))->toBe(1);
});

it('credits nothing when the event invoice is not the one the row holds', function (): void {
    $row = topUpRow(['status' => AiAutoTopUpStatus::Pending, 'stripe_invoice_id' => 'in_mine', 'attempted_at' => now()]);

    postTopUpEvent('invoice.payment_succeeded', topUpInvoice($row->id, 'in_other'))->assertOk();

    expect($row->fresh()->status)->toBe(AiAutoTopUpStatus::Pending)
        ->and($row->fresh()->stripe_invoice_id)->toBe('in_mine')
        ->and(topUpGrants($this->organization))->toBe(0);
});

it('claims nothing and writes no row when billing cannot reach Stripe', function (): void {
    config(['cashier.secret' => null]);

    topUpRun();

    expect(topUpRows($this->organization))->toBe([])
        ->and($this->gateway->calls)->toBe([]);
});

it('fails the row as pack_unavailable when the pack credit changed after the claim', function (): void {
    $row = topUpRow(['status' => AiAutoTopUpStatus::Pending]);
    config(['billing.credit_packs.small.credit_micros' => 20_000_000]);

    topUpRun();

    expect($this->gateway->calls)->toBe([])
        ->and($row->fresh()->failure_reason)->toBe(AiAutoTopUpStop::PackUnavailable)
        ->and($this->setting->fresh()->disabled_reason)->toBe(AiAutoTopUpStop::PackUnavailable);
});

it('tells the owners when a run switches the setting off, whatever the reason', function (Closure $arrange, AiAutoTopUpStop $reason): void {
    Notification::fake();
    $owner = User::factory()->forOrganization($this->organization)->create();
    $arrange($this);

    topUpRun();

    expect($this->setting->fresh()->disabled_reason)->toBe($reason);

    Notification::assertSentToTimes($owner, PaymentFailedNotification::class, 1);
    Notification::assertSentTo($owner, PaymentFailedNotification::class, fn (PaymentFailedNotification $notification): bool => $notification->toMail($owner)->introLines[0] === __('ui.billing.credits.auto.failed_mail', ['organization' => $this->organization->name]));
})->with([
    'refused' => [fn (): AutoTopUpCharge => test()->gateway->charge = AutoTopUpCharge::Refused, AiAutoTopUpStop::PaymentRefused],
    'no card' => [fn (): null => test()->gateway->creditInvoiceId = null, AiAutoTopUpStop::CardMissing],
    'pack withdrawn' => [fn () => config(['billing.credit_packs.small.stripe_price' => null]), AiAutoTopUpStop::PackUnavailable],
    'unconfirmed' => [fn (): AiAutoTopUp => topUpRow(['status' => AiAutoTopUpStatus::Pending, 'stripe_invoice_id' => 'in_old', 'attempted_at' => now()->subHours(30)]), AiAutoTopUpStop::Unconfirmed],
]);

it('charges only an organization with an active subscription', function (string $status, bool $charged): void {
    Subscription::withoutOrganizationScope()->where('organization_id', $this->organization->id)->delete();

    if ($status !== 'none') {
        Subscription::factory()->for($this->organization)->create(['stripe_status' => $status]);
    }

    topUpRun();

    expect(topUpGrants($this->organization))->toBe($charged ? 1 : 0)
        ->and($this->gateway->calls === [])->toBe(! $charged);
})->with([
    'none' => ['none', false],
    'canceled' => ['canceled', false],
    'paused' => ['paused', false],
    'active' => ['active', true],
    'past due' => ['past_due', false],
    'trialing' => ['trialing', false],
]);

it('claims nothing when the threshold is above the pack credit, which would charge on every sweep', function (Closure $arrange): void {
    $arrange($this);

    topUpRun();

    expect($this->gateway->calls)->toBe([])
        ->and(topUpRows($this->organization))->toBe([]);
})->with([
    'threshold above credit' => [fn () => test()->setting->forceFill(['threshold_micros' => 25_000_000])->save()],
]);

it('caps the month at the platform maximum even when the saved limit is higher', function (): void {
    config(['billing.auto_top_up.max_per_month' => 2]);
    $this->setting->forceFill(['monthly_limit' => 8])->save();

    foreach (range(1, 2) as $ignored) {
        topUpRow(['status' => AiAutoTopUpStatus::Failed, 'attempted_at' => now()]);
    }

    topUpRun();

    expect(topUpRows($this->organization))->toHaveCount(2)
        ->and($this->gateway->calls)->toBe([]);
});

it('counts an attempt in the month it was sent, not the month its row was created', function (): void {
    foreach (range(1, 3) as $ignored) {
        topUpRow(['status' => AiAutoTopUpStatus::Failed, 'created_at' => now()->utc()->startOfMonth()->subDay(), 'attempted_at' => now()]);
    }

    topUpRun();

    expect(topUpRows($this->organization))->toHaveCount(3)
        ->and($this->gateway->calls)->toBe([]);
});

it('stops a setting that is on while the person who consented is gone', function (): void {
    Notification::fake();
    $owner = User::factory()->forOrganization($this->organization)->create();
    $this->setting->forceFill(['consented_by_id' => null])->save();

    topUpRun();

    expect($this->gateway->calls)->toBe([])
        ->and(topUpRows($this->organization))->toBe([])
        ->and($this->setting->fresh()->enabled)->toBeFalse()
        ->and($this->setting->fresh()->disabled_reason)->toBe(AiAutoTopUpStop::ConsentMissing);

    Notification::assertSentTo($owner, PaymentFailedNotification::class);
});

it('keeps the row, the setting and the audit entry together when a stop crashes, and never pays the refused row under a second key', function (): void {
    $this->gateway->charge = AutoTopUpCharge::Refused;
    $crashes = 1;
    AiAutoTopUpSetting::saving(function () use (&$crashes): void {
        throw_if($crashes-- > 0, RuntimeException::class, 'database gone');
    });

    expect(fn () => topUpRun())->toThrow(RuntimeException::class, 'database gone')
        ->and(topUpRows($this->organization)[0]->status)->toBe(AiAutoTopUpStatus::Pending)
        ->and($this->setting->fresh()->enabled)->toBeTrue();
    assertTopUpInvariants();

    topUpRun();
    topUpRun();

    expect(topUpRows($this->organization))->toHaveCount(1)
        ->and(topUpRows($this->organization)[0]->failure_reason)->toBe(AiAutoTopUpStop::PaymentRefused)
        ->and($this->setting->fresh()->enabled)->toBeFalse();
    assertTopUpInvariants(stops: 1);
});

it('keeps the stop and its audit entry when the notice cannot be sent, and the next sweep sends it without charging', function (string $which): void {
    $which === 'refused'
        ? $this->gateway->charge = AutoTopUpCharge::Refused
        : $this->setting->forceFill(['consented_by_id' => null])->save();
    $sends = 0;
    Notification::shouldReceive('send')->andReturnUsing(function () use (&$sends): void {
        throw_if(++$sends === 1, RuntimeException::class, 'queue down');
    });

    expect(fn () => topUpRun())->toThrow(RuntimeException::class, 'queue down');

    $calls = $this->gateway->methods();
    $stops = fn (): int => Activity::withoutOrganizationScope()->where('event', 'billing_auto_top_up_stopped')->count();

    expect($this->setting->fresh()->enabled)->toBeFalse()
        ->and($stops())->toBe(1);

    foreach (range(1, 3) as $ignored) {
        $this->artisan('billing:auto-top-up')->assertSuccessful();
    }

    expect($sends)->toBe(2)
        ->and($stops())->toBe(1)
        ->and($this->gateway->methods())->toBe($calls);
})->with(['refused', 'consent']);

it('drops an unsent notice once the setting was turned on again', function (): void {
    $this->setting->forceFill(['consented_by_id' => null])->save();
    $sends = 0;
    Notification::shouldReceive('send')->andReturnUsing(function () use (&$sends): void {
        $sends++;

        throw new RuntimeException('queue down');
    });

    expect(fn () => topUpRun())->toThrow(RuntimeException::class, 'queue down');

    $this->setting->refresh()->forceFill(['enabled' => true, 'disabled_reason' => null, 'consented_by_id' => $this->consenter->id])->save();
    topUpRun();

    expect($sends)->toBe(1)->and(topUpGrants($this->organization))->toBe(1);
});

it('keeps the invoice id a crash left behind, so an opt-out deletes the draft at Stripe', function (string $path): void {
    $http = topUpStripe();
    $http->responses[$path] = [500, ['error' => ['type' => 'api_error', 'message' => 'Fake outage.']]];

    expect(fn () => topUpRun())->toThrow(ApiErrorException::class)
        ->and(topUpRows($this->organization)[0]->stripe_invoice_id)->toBe('in_fake');

    $http->requests = [];
    $http->responses['get /v1/invoices/in_fake'] = [200, ['id' => 'in_fake', 'object' => 'invoice', 'status' => 'draft']];
    $this->setting->forceFill(['enabled' => false])->save();
    topUpRun();

    expect($http->paths())->toBe(['get /v1/invoices/in_fake', 'get /v1/invoiceitems', 'delete /v1/invoices/in_fake'])
        ->and(topUpRows($this->organization)[0]->failure_reason)->toBe(AiAutoTopUpStop::NoLongerDue)
        ->and(topUpGrants($this->organization))->toBe(0);
    assertTopUpInvariants();
})->with(['post /v1/invoiceitems', 'post /v1/invoices/in_fake/finalize'])->after(fn () => FakeStripeHttpClient::uninstall());

it('adds the item and finalizes before it pays a row that crashed half way', function (): void {
    $http = topUpStripe();
    $http->responses['post /v1/invoiceitems'] = [500, ['error' => ['type' => 'api_error', 'message' => 'Fake outage.']]];

    expect(fn () => topUpRun())->toThrow(ApiErrorException::class);

    $http->requests = [];
    unset($http->responses['post /v1/invoiceitems']);
    $http->responses['post /v1/invoices/in_fake/pay'] = [200, ['id' => 'in_fake', 'object' => 'invoice', 'status' => 'paid']];
    topUpRun();

    expect($http->paths())->toBe(['post /v1/invoiceitems', 'post /v1/invoices/in_fake/finalize', 'post /v1/invoices/in_fake/pay'])
        ->and(topUpRows($this->organization)[0]->status)->toBe(AiAutoTopUpStatus::Succeeded)
        ->and(topUpGrants($this->organization))->toBe(1);
})->after(fn () => FakeStripeHttpClient::uninstall());

/**
 * The real adapter over a canned Stripe that has a card on the subscription.
 */
function topUpStripe(): FakeStripeHttpClient
{
    $http = FakeStripeHttpClient::install();
    app()->instance(BillingGateway::class, new CashierBillingGateway());
    $id = Subscription::withoutOrganizationScope()->where('organization_id', test()->organization->id)->sole()->stripe_id;
    $http->responses['get /v1/subscriptions/'.$id] = [200, ['id' => $id, 'object' => 'subscription', 'default_payment_method' => 'pm_1']];

    return $http;
}

it('voids the invoice and stops when the pack is withdrawn before the charge', function (): void {
    $row = topUpRow(['stripe_invoice_id' => 'in_open', 'attempted_at' => now()]);
    config(['billing.credit_packs.small.stripe_price' => null]);

    topUpRun();

    expect($this->gateway->methods())->toBe(['voidInvoice'])
        ->and($row->fresh()->failure_reason)->toBe(AiAutoTopUpStop::PackUnavailable);
    assertTopUpInvariants(stops: 1);
});

it('leaves a paid row paid when a second worker still holds an older copy of it', function (): void {
    $this->gateway->duringCreate = fn () => topUpRun();

    topUpRun();

    [$row] = topUpRows($this->organization);

    expect($row->status)->toBe(AiAutoTopUpStatus::Succeeded)
        ->and($row->failure_reason)->toBeNull()
        ->and(topUpGrants($this->organization))->toBe(1)
        ->and(array_count_values($this->gateway->methods())['payInvoice'])->toBe(1);
    assertTopUpInvariants();
});

it('stops, audits and mails once when two workers are refused on one row', function (): void {
    $this->gateway->charge = AutoTopUpCharge::Refused;
    $this->gateway->duringPay = fn () => topUpRun();

    topUpRun();

    expect(topUpRows($this->organization))->toHaveCount(1)
        ->and(topUpRows($this->organization)[0]->failure_reason)->toBe(AiAutoTopUpStop::PaymentRefused);
    assertTopUpInvariants(stops: 1);
});

it('does not report or stop twice when another worker gave the row up first', function (): void {
    Exceptions::fake();
    topUpRow(['stripe_invoice_id' => 'in_old', 'attempted_at' => now()->subHours(30)]);
    $this->gateway->duringVoid = fn () => topUpRun();

    topUpRun();

    Exceptions::assertReportedCount(1);
    assertTopUpInvariants(stops: 1);
});

it('does not pay when a gate closes while the invoice is being created', function (Closure $close): void {
    $this->gateway->duringCreate = $close;

    topUpRun();

    expect($this->gateway->methods())->not->toContain('payInvoice')
        ->and($this->gateway->methods())->toContain('voidInvoice')
        ->and(topUpRows($this->organization)[0]->failure_reason)->toBe(AiAutoTopUpStop::NoLongerDue)
        ->and(topUpGrants($this->organization))->toBe(0);
    assertTopUpInvariants();
})->with([
    'opt-out' => [fn () => test()->setting->forceFill(['enabled' => false])->save()],
    'platform switch off' => [fn () => config(['billing.auto_top_up.enabled' => false])],
    'archived' => [fn () => test()->organization->delete()],
    'balance refilled' => [fn () => topUpSetBalance(test()->organization, 5_000_000)],
]);

it('stops when the person who agreed can no longer manage billing here', function (Closure $leave): void {
    $leave($this->consenter);

    topUpRun();
    topUpRun();

    expect($this->gateway->calls)->toBe([])
        ->and(topUpRows($this->organization))->toBe([])
        ->and($this->setting->fresh()->enabled)->toBeFalse()
        ->and($this->setting->fresh()->disabled_reason)->toBe(AiAutoTopUpStop::ConsentMissing);
    assertTopUpInvariants(stops: 1);
})->with('departures');

it('does not pay a pending row whose consent is gone, and stops on the next sweep', function (Closure $leave): void {
    $row = topUpRow(['stripe_invoice_id' => 'in_open', 'attempted_at' => now()]);
    $leave($this->consenter);

    topUpRun();
    topUpRun();

    expect($this->gateway->methods())->toBe(['voidInvoice'])
        ->and($row->fresh()->failure_reason)->toBe(AiAutoTopUpStop::NoLongerDue)
        ->and($this->setting->fresh()->disabled_reason)->toBe(AiAutoTopUpStop::ConsentMissing);
    assertTopUpInvariants(stops: 1);
})->with('departures');

dataset('departures', [
    'account deleted' => [fn (User $user) => $user->delete()],
    'account deactivated' => [fn (User $user) => $user->forceFill(['is_active' => false])->save()],
    'left the organization' => [fn (User $user) => OrganizationMembership::query()->where('user_id', $user->id)->delete()],
    'suspended here' => [fn (User $user) => OrganizationMembership::query()->where('user_id', $user->id)->update(['status' => MembershipStatus::Suspended])],
    'lost the billing permission' => [fn (User $user): mixed => OrganizationContext::run(test()->organization, fn (): User => $user->syncRoles([Role::query()->where('organization_id', test()->organization->id)->where('name', 'Member')->sole()]))],
]);

it('stops a setting that no longer qualifies, tells the owners once and never charges it on the old consent', function (Closure $arrange, AiAutoTopUpStop $reason, Closure $clear): void {
    topUpSetBalance($this->organization, 60_000_000);
    $arrange();

    foreach (range(1, 4) as $ignored) {
        $this->artisan('billing:auto-top-up')->assertSuccessful();
    }

    expect($this->setting->fresh()->enabled)->toBeFalse()
        ->and($this->setting->fresh()->disabled_reason)->toBe($reason);
    Notification::assertSentTo($this->owner, PaymentFailedNotification::class, fn (PaymentFailedNotification $notification): bool => $notification->toMail($this->owner)->introLines[0] === __("ui.billing.credits.auto.stopped.{$reason->value}")
        && $notification->toMail($this->owner)->subject === __('ui.billing.credits.auto.stopped_subject', ['organization' => $this->organization->name]));

    $this->travel(200)->days();
    topUpSetBalance($this->organization, 0);
    $clear();
    $this->artisan('billing:auto-top-up')->assertSuccessful();

    expect($this->gateway->calls)->toBe([])
        ->and(topUpRows($this->organization))->toBe([]);
    assertTopUpInvariants(stops: 1);
})->with([
    'no subscription' => [
        fn () => Subscription::withoutOrganizationScope()->delete(),
        AiAutoTopUpStop::SubscriptionInactive,
        fn () => Subscription::factory()->for(test()->organization)->create(),
    ],
    'only a trial' => [
        fn () => Subscription::withoutOrganizationScope()->update(['stripe_status' => 'trialing']),
        AiAutoTopUpStop::SubscriptionInactive,
        fn () => Subscription::withoutOrganizationScope()->update(['stripe_status' => 'active']),
    ],
    'threshold above the pack credit' => [
        fn () => test()->setting->forceFill(['threshold_micros' => 25_000_000])->save(),
        AiAutoTopUpStop::ThresholdAboveCredit,
        fn () => config(['billing.credit_packs.small.credit_micros' => 30_000_000]),
    ],
]);

it('leaves an unqualified setting on while the platform, not the organization, is what is off', function (array $off): void {
    Subscription::withoutOrganizationScope()->delete();
    config($off);

    topUpRun();

    expect($this->setting->fresh()->enabled)->toBeTrue();
    assertTopUpInvariants();
})->with([
    'platform switch' => [['billing.auto_top_up.enabled' => false]],
    'billing' => [['billing.enabled' => false]],
    'blank keys' => [['cashier.secret' => null]],
]);

it('counts a charge first sent last month and paid this month in this month', function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-01-31 23:58:00 UTC'));
    topUpRow(['attempted_at' => now(), 'stripe_invoice_id' => 'in_jan']);
    $this->travelTo(CarbonImmutable::parse('2027-02-01 00:05:00 UTC'));

    foreach (range(1, 6) as $sweep) {
        $this->gateway->creditInvoiceId = "in_feb_{$sweep}";
        topUpRun();
        topUpSetBalance($this->organization, 0);
    }

    expect(topUpGrants($this->organization))->toBe(3)
        ->and(OrganizationContext::run($this->organization, fn (): ?int => BillingAutoTopUpData::current()?->usedThisMonth))->toBe(3);
    assertTopUpInvariants();
});

it('counts a failed row that is paid late in the month the money was taken', function (): void {
    $row = topUpRow(['status' => AiAutoTopUpStatus::Failed, 'failure_reason' => AiAutoTopUpStop::Unconfirmed, 'stripe_invoice_id' => 'in_late', 'attempted_at' => now()->subMonths(2), 'settled_at' => now()->subMonths(2)]);
    $used = fn (): int => OrganizationContext::run($this->organization, fn (): int => AiAutoTopUp::usedThisMonth());

    expect($used())->toBe(0);

    postTopUpEvent('invoice.payment_succeeded', topUpInvoice($row->id, 'in_late'))->assertOk();

    expect($used())->toBe(1);
});

it('voids or settles a pending row while charging is switched off or the organization is archived, and never pays it later', function (Closure $off, Closure $on, bool $paid): void {
    $row = topUpRow(['stripe_invoice_id' => 'in_open', 'attempted_at' => now()->subHour()]);
    $this->gateway->voided = ! $paid;
    $off();

    $this->artisan('billing:auto-top-up')->assertSuccessful();

    expect($this->gateway->methods())->toBe(['voidInvoice'])
        ->and($row->fresh()->status)->toBe($paid ? AiAutoTopUpStatus::Succeeded : AiAutoTopUpStatus::Failed)
        ->and(topUpGrants($this->organization))->toBe($paid ? 1 : 0);

    $on();
    topUpSetBalance($this->organization, 5_000_000);
    $this->artisan('billing:auto-top-up')->assertSuccessful();

    expect($this->gateway->methods())->toBe(['voidInvoice']);
    assertTopUpInvariants();
})->with([
    'platform switch' => [fn () => config(['billing.auto_top_up.enabled' => false]), fn () => config(['billing.auto_top_up.enabled' => true])],
    'billing' => [fn () => config(['billing.enabled' => false]), fn () => config(['billing.enabled' => true])],
    'archived' => [fn () => test()->organization->delete(), fn () => test()->organization->restore()],
])->with(['open' => [false], 'paid' => [true]]);

it('leaves a pending row alone while the Stripe keys are blank, and charges it once when they are back', function (): void {
    $row = topUpRow(['stripe_invoice_id' => 'in_open', 'attempted_at' => now()]);
    config(['cashier.secret' => null]);

    topUpRun();

    expect($this->gateway->calls)->toBe([])
        ->and($row->fresh()->status)->toBe(AiAutoTopUpStatus::Pending);

    config(['cashier.secret' => 'sk_test_offline']);
    topUpRun();

    expect($row->fresh()->status)->toBe(AiAutoTopUpStatus::Succeeded);
    assertTopUpInvariants();
});

it('neither mails nor audits a stop when it gives up a row whose setting the owner already turned off', function (): void {
    Exceptions::fake();
    $row = topUpRow(['stripe_invoice_id' => 'in_old', 'attempted_at' => now()->subHours(24)]);
    $this->setting->forceFill(['enabled' => false])->save();

    topUpRun();

    expect($row->fresh()->failure_reason)->toBe(AiAutoTopUpStop::Unconfirmed)
        ->and($this->setting->fresh()->disabled_reason)->toBeNull();
    assertTopUpInvariants();
});
