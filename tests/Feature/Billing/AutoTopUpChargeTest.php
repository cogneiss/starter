<?php

declare(strict_types=1);

use App\Actions\GrantAiCredits;
use App\Actions\RunAiAutoTopUp;
use App\Enums\AiAutoTopUpStatus;
use App\Enums\AiAutoTopUpStop;
use App\Enums\AutoTopUpCharge;
use App\Models\Activity;
use App\Models\AiAutoTopUp;
use App\Models\AiAutoTopUpSetting;
use App\Models\AiCreditLedgerEntry;
use App\Models\Organization;
use App\Models\Subscription;
use App\Models\User;
use App\Notifications\PaymentFailedNotification;
use App\Support\OrganizationContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Support\FakeBillingGateway;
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

    $this->gateway = FakeBillingGateway::bind();
    $this->organization = Organization::factory()->create(['personal' => false, 'stripe_id' => 'cus_auto']);
    $this->setting = AiAutoTopUpSetting::factory()->create([
        'organization_id' => $this->organization->id,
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

it('buys the pack once for a low balance and credits it once', function (): void {
    topUpRun();
    topUpRun();

    [$row] = topUpRows($this->organization);

    expect($this->gateway->methods())->toBe(['createCreditInvoice', 'payInvoice'])
        ->and($this->gateway->calls[0][2])->toBe(['price_pack_s', ['auto_top_up' => $row->id, 'credit_pack' => 'small'], $row->id])
        ->and($this->gateway->calls[1][2])->toBe(['in_fake', $row->id])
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

    expect($this->gateway->methods())->toBe(['createCreditInvoice', 'payInvoice', 'voidInvoice'])
        ->and($this->gateway->calls[2][2])->toBe(['in_fake', $row->id])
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

    expect($this->gateway->methods())->toBe(['createCreditInvoice', 'payInvoice', 'payInvoice'])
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

    expect($this->gateway->methods())->toBe(['createCreditInvoice', 'payInvoice', 'payInvoice'])
        ->and(array_column($this->gateway->calls, 2)[1][1])->toBe($row->id)
        ->and(array_column($this->gateway->calls, 2)[2][1])->toBe($row->id)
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

    expect($this->gateway->methods())->toBe(['createCreditInvoice', 'createCreditInvoice', 'payInvoice'])
        ->and($this->gateway->calls[0][2][2])->toBe($row->id)
        ->and($this->gateway->calls[1][2][2])->toBe($row->id)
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

it('charges only an organization with an active or trialing subscription', function (string $status, bool $charged): void {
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
    'trialing' => ['trialing', true],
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
