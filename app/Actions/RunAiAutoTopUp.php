<?php

declare(strict_types=1);

namespace App\Actions;

use App\Billing\BillingGateway;
use App\Billing\CashierBillingGateway;
use App\Billing\CreditPack;
use App\Billing\CreditPackCatalog;
use App\Billing\CurrentPlan;
use App\Enums\AiAutoTopUpStatus;
use App\Enums\AiAutoTopUpStop;
use App\Enums\AutoTopUpCharge;
use App\Enums\BillingStanding;
use App\Models\Activity;
use App\Models\AiAutoTopUp;
use App\Models\AiAutoTopUpSetting;
use App\Models\AiCreditLedgerEntry;
use App\Models\Organization;
use App\Notifications\PaymentFailedNotification;
use App\Support\OrganizationContext;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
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
 * A refusal, a missing card or a withdrawn pack switches the setting off.
 *
 * Known limit: the balance can pass zero between two sweeps, and AI calls are
 * refused until the next one, as they are today. A refund or a dispute in
 * Stripe does not take the credit back, as with packs bought by hand. Upgrade
 * path: a ledger reversal on `charge.refunded`.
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
        $now ??= now();

        $this->context->runAs($organization, function () use ($organization, $now): void {
            $topUp = $this->claim($organization, $now);

            if ($topUp instanceof AiAutoTopUp) {
                $this->send($organization, $topUp, $now);
            }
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
            $locked = Organization::withTrashed()->whereKey($organization->getKey())->lockForUpdate()->first();
            $pending = AiAutoTopUp::query()->where('status', AiAutoTopUpStatus::Pending)->oldest()->first();

            if ($pending instanceof AiAutoTopUp) {
                return $pending;
            }

            $setting = AiAutoTopUpSetting::query()->first();

            if ($locked instanceof Organization && $setting instanceof AiAutoTopUpSetting && $setting->enabled && $setting->consented_by_id === null) {
                $this->stop($locked, $setting, AiAutoTopUpStop::ConsentMissing);

                return null;
            }

            if (! $locked instanceof Organization || ! $locked->billsThroughStripe() || ! $this->wanted($locked, $setting)
                || $this->attemptsThisMonth($now) >= min($setting->monthly_limit, config()->integer('billing.auto_top_up.max_per_month'))) {
                return null;
            }

            $pack = $this->packs->find($setting->pack);

            if (! $pack instanceof CreditPack) {
                $this->stop($organization, $setting, AiAutoTopUpStop::PackUnavailable);

                return null;
            }

            if ($setting->threshold_micros > $pack->creditMicros) {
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
     * Attempts sent this calendar month, by the time they were first sent; a
     * row not yet sent counts by the time it was created.
     */
    private function attemptsThisMonth(CarbonInterface $now): int
    {
        $start = $now->copy()->utc()->startOfMonth();

        return AiAutoTopUp::query()
            ->where(fn (Builder $query): Builder => $query->where('attempted_at', '>=', $start)
                ->orWhere(fn (Builder $unsent): Builder => $unsent->whereNull('attempted_at')->where('created_at', '>=', $start)))
            ->count();
    }

    /**
     * Whether the owner's choice, the platform and the organization still call
     * for a charge: switches on, billable and in good standing, balance below
     * the threshold.
     *
     * @phpstan-assert-if-true AiAutoTopUpSetting $setting
     */
    private function wanted(?Organization $organization, ?AiAutoTopUpSetting $setting): bool
    {
        return $organization instanceof Organization && ! $organization->trashed()
            && $organization->billsThroughStripe()
            && $setting instanceof AiAutoTopUpSetting && $setting->enabled && $setting->consented_by_id !== null
            && $organization->subscriptions()->where('type', CashierBillingGateway::SUBSCRIPTION)->whereIn('stripe_status', ['active', 'trialing'])->exists()
            && config()->boolean('billing.auto_top_up.enabled')
            && resolve(CurrentPlan::class)->billable($organization)
            && $this->standing->handle($organization) === BillingStanding::Good
            && AiCreditLedgerEntry::balanceMicros() < $setting->threshold_micros;
    }

    private function send(Organization $organization, AiAutoTopUp $topUp, CarbonInterface $now): void
    {
        $attemptedAt = $topUp->attempted_at;

        if ($attemptedAt === null) {
            $attemptedAt = $now;
            $topUp->forceFill(['attempted_at' => $attemptedAt])->save();
        }

        if ($attemptedAt->lt($now->copy()->subHours(self::RESEND_LIMIT_HOURS))) {
            $this->giveUp($organization, $topUp, $now);

            return;
        }

        $setting = AiAutoTopUpSetting::query()->first();

        if (! $this->wanted(Organization::withTrashed()->whereKey($organization->getKey())->first(), $setting) || $setting->pack !== $topUp->pack) {
            $this->voidOrSettle($organization, $topUp, $topUp->stripe_invoice_id, AiAutoTopUpStop::NoLongerDue, $now);

            return;
        }

        if ($topUp->stripe_invoice_id === null && ! $this->openInvoice($organization, $topUp, $now)) {
            return;
        }

        $invoiceId = (string) $topUp->stripe_invoice_id;

        $charge = $this->gateway->payInvoice($organization, $invoiceId, $topUp->id);

        if ($charge === AutoTopUpCharge::Paid) {
            $this->settle->handle($organization, $topUp, $invoiceId);
        } elseif ($charge === AutoTopUpCharge::Refused) {
            $this->refuse($organization, $topUp, $invoiceId, $now);
        }
    }

    /**
     * Create the invoice for the frozen credit and keep its id. False when the
     * row failed instead: no card, or a pack that is gone or now gives another
     * amount than the one agreed.
     */
    private function openInvoice(Organization $organization, AiAutoTopUp $topUp, CarbonInterface $now): bool
    {
        $pack = $this->packs->find($topUp->pack);
        $price = $pack instanceof CreditPack && $pack->creditMicros === $topUp->credit_micros ? $pack->stripePrice : null;
        $invoiceId = $price === null ? null : $this->gateway->createCreditInvoice($organization, $price, ['auto_top_up' => $topUp->id, 'credit_pack' => $topUp->pack], $topUp->id);

        if ($invoiceId === null) {
            $this->fail($organization, $topUp, $price === null ? AiAutoTopUpStop::PackUnavailable : AiAutoTopUpStop::CardMissing, $now);

            return false;
        }

        $topUp->forceFill(['stripe_invoice_id' => $invoiceId])->save();

        return true;
    }

    private function refuse(Organization $organization, AiAutoTopUp $topUp, string $invoiceId, CarbonInterface $now): void
    {
        $this->voidOrSettle($organization, $topUp, $invoiceId, AiAutoTopUpStop::PaymentRefused, $now);
    }

    /**
     * Past the resend limit the keys no longer protect a repeat, so the only
     * safe move is to ask Stripe what became of the invoice.
     */
    private function giveUp(Organization $organization, AiAutoTopUp $topUp, CarbonInterface $now): void
    {
        $this->voidOrSettle($organization, $topUp, $topUp->stripe_invoice_id, AiAutoTopUpStop::Unconfirmed, $now);
    }

    private function voidOrSettle(Organization $organization, AiAutoTopUp $topUp, ?string $invoiceId, AiAutoTopUpStop $reason, CarbonInterface $now): void
    {
        if ($invoiceId !== null && ! $this->gateway->voidInvoice($organization, $invoiceId, $topUp->id)) {
            $this->settle->handle($organization, $topUp, $invoiceId);

            return;
        }

        $this->fail($organization, $topUp, $reason, $now);

        report_if($reason === AiAutoTopUpStop::Unconfirmed, new RuntimeException("Automatic top-up {$topUp->id} was not confirmed and has been voided."));
    }

    private function fail(Organization $organization, AiAutoTopUp $topUp, AiAutoTopUpStop $reason, CarbonInterface $now): void
    {
        $topUp->forceFill([
            'status' => AiAutoTopUpStatus::Failed,
            'failure_reason' => $reason,
            'settled_at' => $now,
        ])->save();

        $setting = AiAutoTopUpSetting::query()->first();

        if ($reason !== AiAutoTopUpStop::NoLongerDue && $setting instanceof AiAutoTopUpSetting) {
            $this->stop($organization, $setting, $reason);
        }
    }

    /**
     * Switch the setting off with the reason and write one audit entry that has
     * no causer: the system did it. Turning it on again is a person's act.
     */
    private function stop(Organization $organization, AiAutoTopUpSetting $setting, AiAutoTopUpStop $reason): void
    {
        $setting->forceFill(['enabled' => false, 'disabled_reason' => $reason])->save();

        $recipients = resolve(ResolveBillingRecipients::class)->handle($organization);

        if ($recipients->isNotEmpty()) {
            Notification::send($recipients, new PaymentFailedNotification(
                $organization->name,
                null,
                Lang::string('ui.billing.credits.auto.failed_mail', ['organization' => $organization->name]),
            ));
        }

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
}
