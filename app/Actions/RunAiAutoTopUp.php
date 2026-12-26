<?php

declare(strict_types=1);

namespace App\Actions;

use App\Billing\BillingGateway;
use App\Billing\CreditPack;
use App\Billing\CreditPackCatalog;
use App\Billing\CurrentPlan;
use App\Enums\AiAutoTopUpStatus;
use App\Enums\AiAutoTopUpStop;
use App\Enums\AutoTopUpCharge;
use App\Enums\BillingStanding;
use App\Enums\MembershipStatus;
use App\Models\Activity;
use App\Models\AiAutoTopUp;
use App\Models\AiAutoTopUpSetting;
use App\Models\AiCreditLedgerEntry;
use App\Models\Organization;
use App\Models\User;
use App\Notifications\PaymentFailedNotification;
use App\Support\OrganizationContext;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Notification;
use RuntimeException;
use Throwable;

/**
 * Buys an organization's credit pack once when its balance is low and credits
 * it once, whatever crashes in between. The attempt is a row committed before
 * any Stripe call; every Stripe call carries a key built from the row id, so a
 * retry after a crash of unknown outcome repeats nothing. Stripe drops a key
 * after 24 hours, so a row whose first attempt is older than 23 hours is never
 * sent again: the invoice is voided, or settled when it turns out to be paid.
 * A refusal, a missing card, or a setting that no longer qualifies switches the
 * setting off, and a person has to agree again. The row, the setting and the
 * audit entry change together; the notice follows the commit, and a later sweep
 * sends one that failed.
 *
 * Known limit: the balance can pass zero between two sweeps, and AI calls are
 * refused until the next one, as they are today. A refund or a dispute in
 * Stripe does not take the credit back, as with packs bought by hand. Upgrade
 * path: a ledger reversal on `charge.refunded`.
 *
 * Known limit: the credit is frozen on the row and the price is not, so a pack
 * that gets a new price with the same credit after the claim is charged at the
 * new price. Upgrade path: store the price id on the row, a schema change.
 */
final readonly class RunAiAutoTopUp
{
    /** Stripe's key window is 24 hours; stay an hour inside it. */
    private const int RESEND_LIMIT_HOURS = 23;

    public function __construct(
        private BillingGateway $gateway,
        private CreditPackCatalog $packs,
        private ResolveBillingStanding $standing,
        private SettleAiAutoTopUp $settle,
        private OrganizationContext $context,
    ) {}

    /**
     * @throws Throwable when a Stripe call has an unknown outcome; the row stays pending and the next run sends the same keys
     */
    public function handle(Organization $organization, ?CarbonInterface $now = null): void
    {
        // Without keys no invoice can be paid or voided, so an open row waits for them.
        if (! $organization->billsThroughStripe()) {
            return;
        }

        $now ??= now();

        $this->context->runAs($organization, function () use ($organization, $now): void {
            $topUp = $this->claim($organization, $now);

            if ($topUp instanceof AiAutoTopUp) {
                $this->send($organization, $topUp, $now);
            }

            $this->notify($organization);
        });
    }

    /**
     * Decide under the organization row lock and commit the pending row before
     * Stripe hears anything. A pending row found under the lock is returned
     * as it is, so two overlapping runs never open two attempts.
     */
    private function claim(Organization $organization, CarbonInterface $now): ?AiAutoTopUp
    {
        return DB::transaction(function () use ($organization, $now): ?AiAutoTopUp {
            $locked = $this->lock($organization);
            $pending = AiAutoTopUp::query()->where('status', AiAutoTopUpStatus::Pending)->oldest()->first();

            if ($pending instanceof AiAutoTopUp) {
                return $pending;
            }

            $setting = AiAutoTopUpSetting::query()->first();

            if (! $setting instanceof AiAutoTopUpSetting || ! $setting->enabled || ! $this->open($locked)) {
                return null;
            }

            $pack = $this->qualify($locked, $setting);

            if ($pack instanceof AiAutoTopUpStop) {
                $this->stop($locked, $setting, $pack);

                return null;
            }

            if (! $this->short($locked, $setting)
                || AiAutoTopUp::usedThisMonth($now) >= min($setting->monthly_limit, config()->integer('billing.auto_top_up.max_per_month'))) {
                return null;
            }

            $topUp = new AiAutoTopUp();
            $topUp->forceFill([
                'pack' => $pack->key,
                'credit_micros' => $pack->creditMicros,
                'status' => AiAutoTopUpStatus::Pending,
            ])->save();

            return $topUp;
        });
    }

    /**
     * Every write here takes this lock first, then the row, then the setting.
     */
    private function lock(Organization $organization): Organization
    {
        return Organization::withTrashed()->whereKey($organization->getKey())->lockForUpdate()->firstOrFail();
    }

    /**
     * Whether the platform charges this organization at all. None of it is the
     * owner's doing, so a no waits and switches nothing off.
     */
    private function open(Organization $organization): bool
    {
        return ! $organization->trashed()
            && $organization->billsThroughStripe()
            && config()->boolean('billing.auto_top_up.enabled')
            && resolve(CurrentPlan::class)->billable($organization);
    }

    /**
     * The pack to buy, or why the setting no longer qualifies. It is asked on
     * every sweep, whatever the balance: a setting left on in silence would
     * charge an old consent the day the obstacle went away.
     */
    private function qualify(Organization $organization, AiAutoTopUpSetting $setting): CreditPack|AiAutoTopUpStop
    {
        $pack = $this->packs->find($setting->pack);

        return match (true) {
            ! $this->consented($organization, $setting) => AiAutoTopUpStop::ConsentMissing,
            ! $organization->hasActiveSubscription() => AiAutoTopUpStop::SubscriptionInactive,
            ! $pack instanceof CreditPack => AiAutoTopUpStop::PackUnavailable,
            $setting->threshold_micros > $pack->creditMicros => AiAutoTopUpStop::ThresholdAboveCredit,
            default => $pack,
        };
    }

    /**
     * Whether the person who agreed is still an active member here who may
     * manage billing, which is what it took to agree.
     */
    private function consented(Organization $organization, AiAutoTopUpSetting $setting): bool
    {
        $user = $organization->users()
            ->wherePivot('status', MembershipStatus::Active->value)
            ->where('users.is_active', true)
            ->whereKey($setting->consented_by_id)
            ->first();

        return $user instanceof User && Gate::forUser($user)->allows('manageBilling', $organization);
    }

    private function short(Organization $organization, AiAutoTopUpSetting $setting): bool
    {
        return $this->standing->handle($organization) === BillingStanding::Good
            && AiCreditLedgerEntry::balanceMicros() < $setting->threshold_micros;
    }

    /**
     * Whether the row may still be charged, read afresh: another worker has not
     * closed it, and the owner, the platform and the balance still call for it.
     *
     * @phpstan-impure
     */
    private function due(Organization $organization, AiAutoTopUp $topUp): bool
    {
        $current = Organization::withTrashed()->whereKey($organization->getKey())->firstOrFail();
        $setting = AiAutoTopUpSetting::query()->first();

        return AiAutoTopUp::query()->whereKey($topUp->getKey())->where('status', AiAutoTopUpStatus::Pending)->exists()
            && $setting instanceof AiAutoTopUpSetting && $setting->enabled && $setting->pack === $topUp->pack
            && $this->open($current)
            && $this->consented($current, $setting)
            && $current->hasActiveSubscription()
            && $this->short($current, $setting);
    }

    private function send(Organization $organization, AiAutoTopUp $topUp, CarbonInterface $now): void
    {
        $attemptedAt = $topUp->attempted_at;

        if ($attemptedAt === null) {
            $attemptedAt = $now;
            $topUp->forceFill(['attempted_at' => $attemptedAt])->save();
        }

        // Past the resend limit the keys no longer protect a repeat, so the only
        // safe move is to ask Stripe what became of the invoice.
        if ($attemptedAt->lt($now->copy()->subHours(self::RESEND_LIMIT_HOURS))) {
            $this->voidOrSettle($organization, $topUp, AiAutoTopUpStop::Unconfirmed, $now);

            return;
        }

        if (! $this->due($organization, $topUp)) {
            $this->voidOrSettle($organization, $topUp, AiAutoTopUpStop::NoLongerDue, $now);

            return;
        }

        $stop = $this->openInvoice($organization, $topUp);

        // Asked again right before the money moves: the calls above take seconds.
        if (! $stop instanceof AiAutoTopUpStop && ! $this->due($organization, $topUp)) {
            $stop = AiAutoTopUpStop::NoLongerDue;
        }

        if ($stop instanceof AiAutoTopUpStop) {
            $this->voidOrSettle($organization, $topUp, $stop, $now);

            return;
        }

        $invoiceId = (string) $topUp->stripe_invoice_id;
        $charge = $this->gateway->payInvoice($organization, $invoiceId, $topUp->id);

        if ($charge === AutoTopUpCharge::Paid) {
            $this->settle->handle($organization, $topUp, $invoiceId);
        } elseif ($charge === AutoTopUpCharge::Refused) {
            $this->voidOrSettle($organization, $topUp, AiAutoTopUpStop::PaymentRefused, $now);
        }
    }

    /**
     * Create the invoice, keep its id at once, then fill and finalize it. A row
     * that already has an id is finalized again under the same keys, because the
     * crash may have come before that step. Returns why it cannot be charged: no
     * card, or a pack that is gone or now gives another amount than agreed.
     */
    private function openInvoice(Organization $organization, AiAutoTopUp $topUp): ?AiAutoTopUpStop
    {
        $pack = $this->packs->find($topUp->pack);

        if (! $pack instanceof CreditPack || $pack->creditMicros !== $topUp->credit_micros) {
            return AiAutoTopUpStop::PackUnavailable;
        }

        if ($topUp->stripe_invoice_id === null) {
            $invoiceId = $this->gateway->createCreditInvoice($organization, ['auto_top_up' => $topUp->id, 'credit_pack' => $topUp->pack], $topUp->id);

            if ($invoiceId === null) {
                return AiAutoTopUpStop::CardMissing;
            }

            $topUp->forceFill(['stripe_invoice_id' => $invoiceId])->save();
        }

        $this->gateway->finalizeCreditInvoice($organization, (string) $topUp->stripe_invoice_id, $pack->stripePrice, $topUp->id);

        return null;
    }

    private function voidOrSettle(Organization $organization, AiAutoTopUp $topUp, AiAutoTopUpStop $reason, CarbonInterface $now): void
    {
        $invoiceId = $topUp->stripe_invoice_id;

        if ($invoiceId !== null && ! $this->gateway->voidInvoice($organization, $invoiceId, $topUp->id)) {
            $this->settle->handle($organization, $topUp, $invoiceId);

            return;
        }

        $failed = $this->fail($organization, $topUp, $reason, $now);

        report_if($failed && $reason === AiAutoTopUpStop::Unconfirmed, new RuntimeException("Automatic top-up {$topUp->id} was not confirmed and has been voided."));
    }

    /**
     * Fail the row and switch the setting off in one transaction. False when
     * another worker closed the row first, and then nothing is changed.
     */
    private function fail(Organization $organization, AiAutoTopUp $topUp, AiAutoTopUpStop $reason, CarbonInterface $now): bool
    {
        return DB::transaction(function () use ($organization, $topUp, $reason, $now): bool {
            $locked = $this->lock($organization);
            $row = AiAutoTopUp::query()->whereKey($topUp->getKey())->where('status', AiAutoTopUpStatus::Pending)->lockForUpdate()->first();

            if (! $row instanceof AiAutoTopUp) {
                return false;
            }

            $row->forceFill([
                'status' => AiAutoTopUpStatus::Failed,
                'failure_reason' => $reason,
                'settled_at' => $now,
            ])->save();

            $setting = AiAutoTopUpSetting::query()->first();

            if ($reason !== AiAutoTopUpStop::NoLongerDue && $setting instanceof AiAutoTopUpSetting && $setting->enabled) {
                $this->stop($locked, $setting, $reason);
            }

            return true;
        });
    }

    /**
     * Switch the setting off with the reason and write one audit entry that has
     * no causer: the system did it. Turning it on again is a person's act. Call
     * it inside the transaction that decided it.
     */
    private function stop(Organization $organization, AiAutoTopUpSetting $setting, AiAutoTopUpStop $reason): void
    {
        $setting->forceFill(['enabled' => false, 'disabled_reason' => $reason])->save();

        Activity::query()->create([
            'organization_id' => $organization->id,
            'log_name' => 'audit',
            'description' => 'billing_auto_top_up_stopped Organization',
            'subject_type' => $organization->getMorphClass(),
            'subject_id' => $organization->getKey(),
            'event' => 'billing_auto_top_up_stopped',
            'properties' => ['before' => ['enabled' => true], 'after' => ['enabled' => false, 'disabled_reason' => $reason->value]],
        ]);
    }

    /**
     * Tell the owners about a stop that is committed, once. The saved setting is
     * what says a notice is owed, and the sweep queues a run while it is.
     *
     * Known limit: the claim is a cache entry, as for a failed payment, so
     * clearing the cache can repeat the notice of a stop of the last days, and a
     * process killed during the send loses it; the billing page still says why.
     */
    private function notify(Organization $organization): void
    {
        $setting = AiAutoTopUpSetting::query()->first();
        $notice = $setting?->stopNotice();
        $reason = $setting?->disabled_reason;

        if ($notice === null || ! $reason instanceof AiAutoTopUpStop) {
            return;
        }

        $key = $organization->cacheKey($notice);

        // Claimed before the send, so an overlapping run sends nothing.
        if (! Cache::add($key, true, now()->addDays(AiAutoTopUpSetting::NOTICE_DAYS + 1))) {
            return;
        }

        $name = ['organization' => $organization->name];
        $charging = in_array($reason, [AiAutoTopUpStop::PaymentRefused, AiAutoTopUpStop::CardMissing, AiAutoTopUpStop::PackUnavailable, AiAutoTopUpStop::Unconfirmed], true);

        try {
            Notification::send(resolve(ResolveBillingRecipients::class)->handle($organization), new PaymentFailedNotification(
                $organization->name,
                null,
                $charging ? Lang::string('ui.billing.credits.auto.failed_mail', $name) : Lang::string("ui.billing.credits.auto.stopped.{$reason->value}"),
                $charging ? null : Lang::string('ui.billing.credits.auto.stopped_subject', $name),
            ));
        } catch (Throwable $throwable) {
            // Release the claim so that the next sweep sends the notice.
            Cache::forget($key);

            throw $throwable;
        }
    }
}
