<?php

declare(strict_types=1);

use App\Actions\CaptureRevenueSnapshot;
use App\Console\Commands\SnapshotRevenueCommand;
use App\Models\Organization;
use App\Models\RevenueSnapshot;
use App\Models\Subscription;
use App\Models\SubscriptionItem;
use App\Support\RowSecurity;
use Closure;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;

beforeEach(function (): void {
    config()->set('billing.enabled', true);
    config()->set('billing.plans.pro.stripe_prices', ['monthly' => 'price_pro_m', 'yearly' => 'price_pro_y']);
    config()->set('billing.plans.pro.amounts', ['monthly' => 10_000_000, 'yearly' => 100_000_000]);
    $this->travelTo(today()->addHours(1));
});

function revenuePayer(string $price = 'price_pro_m', ?int $quantity = 1, array $state = []): Subscription
{
    return Subscription::factory()->create([
        'organization_id' => Organization::factory()->create(['personal' => false])->id,
        'stripe_price' => $price,
        'quantity' => $quantity,
        ...$state,
    ]);
}

function captureRevenue(): ?RevenueSnapshot
{
    return resolve(CaptureRevenueSnapshot::class)->handle();
}

function storedMrr(Subscription $subscription): int
{
    return (int) DB::table('subscriptions')->where('id', $subscription->id)->value('snapshot_mrr_micros');
}

function nextRevenueDay(): void
{
    test()->travel(1)->day();
}

it('counts monthly, yearly and multi-seat subscriptions', function (): void {
    revenuePayer('price_pro_m', 1);
    revenuePayer('price_pro_m', 3);
    revenuePayer('price_pro_y', 2);
    revenuePayer('price_pro_y', 1, ['stripe_status' => 'past_due']);

    $snapshot = captureRevenue();

    // 10 + 30 + 200/12 (16.666666 rounded down) + 100/12 (8.333333) in micros
    expect($snapshot->mrr_micros)->toBe(10_000_000 + 30_000_000 + 16_666_666 + 8_333_333)
        ->and($snapshot->paying_subscriptions)->toBe(4)
        ->and($snapshot->currency)->toBe('USD');
});

it('counts the plan item of a two-item subscription only', function (): void {
    $subscription = revenuePayer('price_pro_m', 1);
    $subscription->update(['stripe_price' => null, 'quantity' => null]);
    SubscriptionItem::factory()->create(['subscription_id' => $subscription->id, 'stripe_price' => 'price_usage', 'quantity' => 1]);
    SubscriptionItem::factory()->create(['subscription_id' => $subscription->id, 'stripe_price' => 'price_pro_m', 'quantity' => 4]);

    expect(captureRevenue()->mrr_micros)->toBe(40_000_000);
});

it('leaves out trials, unpaid, incomplete, ended and other subscription types', function (): void {
    revenuePayer('price_pro_m', 1, ['stripe_status' => 'trialing']);
    revenuePayer('price_pro_m', 1, ['stripe_status' => 'unpaid']);
    revenuePayer('price_pro_m', 1, ['stripe_status' => 'incomplete']);
    revenuePayer('price_pro_m', 1, ['ends_at' => now()->subDay()]);
    revenuePayer('price_pro_m', 1, ['type' => 'addon']);
    revenuePayer('price_pro_m', 1, ['stripe_status' => 'trialing', 'ends_at' => now()->subDay()]);
    $cancelling = revenuePayer('price_pro_m', 1, ['ends_at' => now()->addWeek()]);

    $snapshot = captureRevenue();

    expect($snapshot->mrr_micros)->toBe(10_000_000)
        ->and($snapshot->paying_subscriptions)->toBe(1)
        ->and($snapshot->trialing_subscriptions)->toBe(1)
        ->and(storedMrr($cancelling))->toBe(10_000_000);
});

it('shows an unknown amount as unpriced and keeps its last counted value', function (): void {
    $subscription = revenuePayer('price_pro_m', 2);
    captureRevenue();
    nextRevenueDay();

    config()->set('billing.plans.pro.amounts', ['monthly' => null, 'yearly' => null]);
    $unknown = revenuePayer('price_pro_m', 1);
    $unmapped = revenuePayer('price_gone', 1);

    $snapshot = captureRevenue();

    expect($snapshot->unpriced_subscriptions)->toBe(3)
        ->and($snapshot->mrr_micros)->toBe(20_000_000)
        ->and($snapshot->paying_subscriptions)->toBe(1)
        ->and($snapshot->churned_mrr_micros)->toBe(0)
        ->and($snapshot->new_mrr_micros)->toBe(0)
        ->and(storedMrr($subscription))->toBe(20_000_000)
        ->and(storedMrr($unknown))->toBe(0)
        ->and(storedMrr($unmapped))->toBe(0);
});

it('writes a baseline with no movement on the first run', function (): void {
    revenuePayer('price_pro_m', 2);

    $snapshot = captureRevenue();

    expect($snapshot->mrr_micros)->toBe(20_000_000)
        ->and($snapshot->new_mrr_micros)->toBe(0)
        ->and($snapshot->new_subscriptions)->toBe(0)
        ->and($snapshot->expansion_mrr_micros)->toBe(0)
        ->and($snapshot->contraction_mrr_micros)->toBe(0)
        ->and($snapshot->churned_mrr_micros)->toBe(0)
        ->and($snapshot->churned_subscriptions)->toBe(0)
        ->and($snapshot->paying_subscriptions)->toBe(1);
});

it('splits the movement into new, expansion, contraction and churn', function (): void {
    $grows = revenuePayer('price_pro_m', 1);
    $shrinks = revenuePayer('price_pro_m', 4);
    $leaves = revenuePayer('price_pro_m', 2);
    $past = revenuePayer('price_pro_m', 1);
    captureRevenue();
    nextRevenueDay();

    $grows->update(['quantity' => 3]);
    $shrinks->update(['quantity' => 3]);
    $leaves->update(['stripe_status' => 'canceled', 'ends_at' => now()]);
    revenuePayer('price_pro_m', 5);

    $snapshot = captureRevenue();

    expect($snapshot->new_mrr_micros)->toBe(50_000_000)
        ->and($snapshot->new_subscriptions)->toBe(1)
        ->and($snapshot->expansion_mrr_micros)->toBe(20_000_000)
        ->and($snapshot->contraction_mrr_micros)->toBe(10_000_000)
        ->and($snapshot->churned_mrr_micros)->toBe(20_000_000)
        ->and($snapshot->churned_subscriptions)->toBe(1)
        ->and($snapshot->paying_subscriptions)->toBe(4)
        ->and(storedMrr($leaves))->toBe(0)
        ->and(storedMrr($past))->toBe(10_000_000);
});

it('reconciles every snapshot after the first, including a day with a purge', function (): void {
    $a = revenuePayer('price_pro_m', 2);
    $b = revenuePayer('price_pro_y', 12);
    $c = revenuePayer('price_pro_m', 1, ['stripe_status' => 'trialing']);
    captureRevenue();

    nextRevenueDay();
    $c->update(['stripe_status' => 'active', 'trial_ends_at' => null]);
    $a->update(['quantity' => 5]);
    captureRevenue();

    nextRevenueDay();
    // A purge removes the row: its MRR is gone without a status change.
    RowSecurity::bypass(fn () => DB::table('subscriptions')->where('id', $b->id)->delete());
    revenuePayer('price_pro_m', 7);
    captureRevenue();

    nextRevenueDay();
    $a->update(['quantity' => 1]);
    captureRevenue();

    $snapshots = RevenueSnapshot::query()->oldest('captured_on')->get();

    expect($snapshots)->toHaveCount(4);

    foreach ($snapshots->slice(1) as $index => $snapshot) {
        $previous = $snapshots[$index - 1];

        expect($snapshot->mrr_micros)->toBe(
            $previous->mrr_micros + $snapshot->new_mrr_micros + $snapshot->expansion_mrr_micros
            - $snapshot->contraction_mrr_micros - $snapshot->churned_mrr_micros,
        )->and($snapshot->paying_subscriptions)->toBe(
            $previous->paying_subscriptions + $snapshot->new_subscriptions - $snapshot->churned_subscriptions,
        );
    }

    expect($snapshots[2]->churned_mrr_micros)->toBe(100_000_000)
        ->and($snapshots[2]->churned_subscriptions)->toBe(1);
});

it('does not count a lapsed trial as churn', function (): void {
    $kept = revenuePayer('price_pro_m', 1);
    $trial = revenuePayer('price_pro_m', 1, ['stripe_status' => 'trialing', 'trial_ends_at' => now()->addDays(3)]);
    captureRevenue();
    nextRevenueDay();

    $trial->update(['stripe_status' => 'canceled', 'trial_ends_at' => null, 'ends_at' => now()]);

    $snapshot = captureRevenue();

    expect($snapshot->churned_mrr_micros)->toBe(0)
        ->and($snapshot->churned_subscriptions)->toBe(0)
        ->and($snapshot->mrr_micros)->toBe(10_000_000)
        ->and($snapshot->trialing_subscriptions)->toBe(0)
        ->and(storedMrr($kept))->toBe(10_000_000);
});

it('leaves every subscriptions.updated_at alone', function (): void {
    $subscription = revenuePayer('price_pro_m', 2, ['updated_at' => now()->subDays(9)->startOfSecond()]);
    $before = DB::table('subscriptions')->where('id', $subscription->id)->value('updated_at');

    captureRevenue();

    expect(DB::table('subscriptions')->where('id', $subscription->id)->value('updated_at'))->toBe($before)
        ->and(storedMrr($subscription))->toBe(20_000_000);
});

it('writes nothing on a second run the same day', function (): void {
    $subscription = revenuePayer('price_pro_m', 1);
    captureRevenue();
    $subscription->update(['quantity' => 9]);

    expect(captureRevenue())->toBeNull()
        ->and(RevenueSnapshot::query()->count())->toBe(1)
        ->and(storedMrr($subscription))->toBe(10_000_000);
});

it('runs from the command and does nothing while billing is off', function (): void {
    revenuePayer('price_pro_m', 1);

    $this->artisan(SnapshotRevenueCommand::class)->expectsOutputToContain('Captured MRR of 10000000 micros')->assertSuccessful();
    $this->artisan(SnapshotRevenueCommand::class)->expectsOutputToContain('No snapshot written')->assertSuccessful();

    config()->set('billing.enabled', false);
    nextRevenueDay();
    $this->artisan(SnapshotRevenueCommand::class)->expectsOutputToContain('not enabled')->assertSuccessful();

    expect(RevenueSnapshot::query()->count())->toBe(1);
});

it('is scheduled daily at 00:10', function (): void {
    $event = collect(resolve(Schedule::class)->events())
        ->first(fn ($event): bool => str_contains((string) $event->command, 'billing:snapshot-revenue'));

    expect($event->expression)->toBe('10 0 * * *');
});

it('writes no baseline while a paying subscription is unpriced, then baselines without movement once it is priced', function (): void {
    config()->set('billing.plans.pro.amounts', ['monthly' => null, 'yearly' => null]);
    $payer = revenuePayer('price_pro_m', 3);

    expect(captureRevenue())->toBeNull()
        ->and(RevenueSnapshot::query()->count())->toBe(0)
        ->and(storedMrr($payer))->toBe(0);

    config()->set('billing.plans.pro.amounts', ['monthly' => 10_000_000, 'yearly' => 100_000_000]);
    nextRevenueDay();
    $baseline = captureRevenue();

    expect($baseline->mrr_micros)->toBe(30_000_000)
        ->and($baseline->new_mrr_micros)->toBe(0)
        ->and($baseline->new_subscriptions)->toBe(0)
        ->and($baseline->churned_mrr_micros)->toBe(0)
        ->and(storedMrr($payer))->toBe(30_000_000);
});

it('writes a baseline of 0 when nobody pays, so a first payer is new', function (): void {
    expect(captureRevenue()->mrr_micros)->toBe(0);
    nextRevenueDay();
    revenuePayer('price_pro_m', 2);

    $snapshot = captureRevenue();

    expect($snapshot->new_mrr_micros)->toBe(20_000_000)
        ->and($snapshot->new_subscriptions)->toBe(1);
});

it('returns null and rolls back when another run wrote the row first', function (): void {
    $payer = revenuePayer('price_pro_m', 1);
    Event::listen('eloquent.creating: '.RevenueSnapshot::class, function (): void {
        DB::table('revenue_snapshots')->insert([
            'id' => (string) Str::uuid(),
            'captured_on' => today()->toDateString(),
            'currency' => 'USD',
            'mrr_micros' => 0,
            'paying_subscriptions' => 0,
        ]);
    });

    expect(captureRevenue())->toBeNull()
        ->and(RevenueSnapshot::query()->count())->toBe(0)
        ->and(storedMrr($payer))->toBe(0);
});

it('files each movement under the right column', function (Closure $setup, array $steps, array $expected, int $days): void {
    $subscription = $setup();
    captureRevenue();

    foreach ($steps as $index => $step) {
        $this->travel($index === 0 ? $days : 1)->days();
        $step($subscription);

        if ($index < count($steps) - 1) {
            captureRevenue();
        }
    }

    $final = captureRevenue();

    expect([
        'new' => $final->new_mrr_micros,
        'expansion' => $final->expansion_mrr_micros,
        'contraction' => $final->contraction_mrr_micros,
        'churned' => $final->churned_mrr_micros,
        'new_count' => $final->new_subscriptions,
        'churned_count' => $final->churned_subscriptions,
    ])->toBe($expected);
})->with([
    'monthly to yearly' => [
        fn (): Subscription => revenuePayer('price_pro_m', 1),
        [fn (Subscription $s) => $s->update(['stripe_price' => 'price_pro_y'])],
        ['new' => 0, 'expansion' => 0, 'contraction' => 1_666_667, 'churned' => 0, 'new_count' => 0, 'churned_count' => 0],
        1,
    ],
    'a converted trial is new at its paid amount' => [
        fn (): Subscription => revenuePayer('price_pro_m', 3, ['stripe_status' => 'trialing']),
        [fn (Subscription $s) => $s->update(['stripe_status' => 'active'])],
        ['new' => 30_000_000, 'expansion' => 0, 'contraction' => 0, 'churned' => 0, 'new_count' => 1, 'churned_count' => 0],
        1,
    ],
    'a lapsed trial is not churn' => [
        fn (): Subscription => revenuePayer('price_pro_m', 3, ['stripe_status' => 'trialing']),
        [fn (Subscription $s) => $s->update(['stripe_status' => 'canceled', 'trial_ends_at' => null, 'ends_at' => now()])],
        ['new' => 0, 'expansion' => 0, 'contraction' => 0, 'churned' => 0, 'new_count' => 0, 'churned_count' => 0],
        1,
    ],
    'a scheduled cancel counts until it ends, then is churn' => [
        fn (): Subscription => revenuePayer('price_pro_m', 1, ['ends_at' => now()->addHours(12)]),
        [fn (Subscription $s) => $s->touch()],
        ['new' => 0, 'expansion' => 0, 'contraction' => 0, 'churned' => 10_000_000, 'new_count' => 0, 'churned_count' => 1],
        1,
    ],
    'past due to unpaid' => [
        fn (): Subscription => revenuePayer('price_pro_m', 1, ['stripe_status' => 'past_due']),
        [fn (Subscription $s) => $s->update(['stripe_status' => 'unpaid'])],
        ['new' => 0, 'expansion' => 0, 'contraction' => 0, 'churned' => 10_000_000, 'new_count' => 0, 'churned_count' => 1],
        1,
    ],
    'paused' => [
        fn (): Subscription => revenuePayer('price_pro_m', 2),
        [fn (Subscription $s) => $s->update(['stripe_status' => 'paused'])],
        ['new' => 0, 'expansion' => 0, 'contraction' => 0, 'churned' => 20_000_000, 'new_count' => 0, 'churned_count' => 1],
        1,
    ],
    'unpriced, then canceled' => [
        fn (): Subscription => revenuePayer('price_pro_m', 2),
        [
            fn () => config()->set('billing.plans.pro.amounts', ['monthly' => null, 'yearly' => null]),
            fn (Subscription $s) => $s->update(['stripe_status' => 'canceled', 'ends_at' => now()]),
        ],
        ['new' => 0, 'expansion' => 0, 'contraction' => 0, 'churned' => 20_000_000, 'new_count' => 0, 'churned_count' => 1],
        1,
    ],
    'a skipped day rolls into the next snapshot' => [
        fn (): Subscription => revenuePayer('price_pro_m', 1),
        [function (Subscription $s): void {
            $s->update(['quantity' => 3]);
            revenuePayer('price_pro_m', 1);
        }],
        ['new' => 10_000_000, 'expansion' => 20_000_000, 'contraction' => 0, 'churned' => 0, 'new_count' => 1, 'churned_count' => 0],
        2,
    ],
]);
