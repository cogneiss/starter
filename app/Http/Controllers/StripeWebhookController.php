<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\GrantAiCredits;
use App\Actions\GrantPlanCredits;
use App\Actions\GrantTrialCredits;
use App\Actions\SettleAiAutoTopUp;
use App\Billing\CreditPackCatalog;
use App\Billing\CurrentPlan;
use App\Enums\MembershipStatus;
use App\Models\AiAutoTopUp;
use App\Models\Organization;
use App\Models\User;
use App\Notifications\PaymentFailedNotification;
use App\Notifications\TrialEndingNotification;
use App\Support\OrganizationContext;
use App\Support\RowSecurity;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Laravel\Cashier\Http\Controllers\WebhookController;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Receives Stripe's events. The signature is verified by Cashier's middleware,
 * which the parent constructor attaches whenever a secret is configured, and
 * the route itself answers 404 without one (EnsureStripeWebhookConfigured).
 *
 * A request carries no organization, so the customer id is mapped to one here
 * and the handler runs bound to it: scoped writes and row security then see
 * that organization and no other.
 */
final class StripeWebhookController extends WebhookController
{
    private const int REPLAY_WINDOW_HOURS = 24;

    private const int TRIAL_NOTICE_DAYS = 7;

    private const int PAYMENT_FAILED_NOTICE_DAYS = 90;

    public function handleWebhook(Request $request): Response
    {
        $payload = json_decode($request->getContent(), true);

        if (! is_array($payload) || ! is_string($payload['type'] ?? null)) {
            return new Response('Ignored', 200);
        }

        $eventId = $payload['id'] ?? null;

        $replayKey = is_string($eventId) ? "stripe-event:{$eventId}" : null;

        // A replayed event id is acknowledged and not processed again.
        if ($replayKey !== null && ! Cache::add($replayKey, true, now()->addHours(self::REPLAY_WINDOW_HOURS))) {
            return new Response('Webhook Handled', 200);
        }

        try {
            $organization = $this->organizationFor($payload);

            if (! $organization instanceof Organization) {
                return $this->missingMethod();
            }

            return resolve(OrganizationContext::class)->runAs($organization, fn (): Response => parent::handleWebhook($request));
        } catch (Throwable $throwable) {
            // The event was not processed, and Stripe retries it under the same
            // id: release the id so the retry is not acknowledged unseen.
            if ($replayKey !== null) {
                Cache::forget($replayKey);
            }

            throw $throwable;
        }
    }

    /**
     * Cashier stores the subscription first; a trialing one then gets its trial
     * AI credit, once per organization.
     *
     * @param  array<mixed>  $payload
     */
    protected function handleCustomerSubscriptionCreated(array $payload): Response
    {
        $response = parent::handleCustomerSubscriptionCreated($payload);
        $subscription = data_get($payload, 'data.object');
        $customer = data_get($subscription, 'customer');
        $organization = is_string($customer) ? $this->findOrganization($customer) : null;

        if (is_array($subscription) && $organization instanceof Organization) {
            /** @var array<string, mixed> $subscription */
            resolve(GrantTrialCredits::class)->handle($organization, $subscription);
        }

        return $response;
    }

    /**
     * Cashier returns nothing after deleting an `incomplete_expired`
     * subscription, which is still a handled event.
     *
     * @param  array<mixed>  $payload
     */
    protected function handleCustomerSubscriptionUpdated(array $payload): Response
    {
        return parent::handleCustomerSubscriptionUpdated($payload) ?? $this->successMethod();
    }

    /**
     * Tell the owners the trial is about to end, once per subscription and trial
     * end. A subscription that ends at or before the trial end charges nothing,
     * so it gets no notice.
     *
     * @param  array<string, mixed>  $payload
     */
    protected function handleCustomerSubscriptionTrialWillEnd(array $payload): Response
    {
        $customer = data_get($payload, 'data.object.customer');
        $subscriptionId = data_get($payload, 'data.object.id');
        $trialEnd = data_get($payload, 'data.object.trial_end');
        $cancelAt = data_get($payload, 'data.object.cancel_at');
        $cancels = is_int($cancelAt)
            ? is_int($trialEnd) && $cancelAt <= $trialEnd
            : data_get($payload, 'data.object.cancel_at_period_end') === true;
        $organization = is_string($customer) ? $this->findOrganization($customer) : null;

        if ($cancels || ! $organization instanceof Organization || ! is_string($subscriptionId) || ! is_int($trialEnd)) {
            return $this->successMethod();
        }

        $recipients = $this->billingNoticeRecipients($organization);
        $key = $organization->cacheKey("trial-ending:{$subscriptionId}:{$trialEnd}");

        // Claimed before the send, so an overlapping delivery sends nothing.
        if ($recipients->isEmpty() || ! Cache::add($key, true, now()->addDays(self::TRIAL_NOTICE_DAYS))) {
            return $this->successMethod();
        }

        try {
            Notification::send($recipients, new TrialEndingNotification($organization->name, CarbonImmutable::createFromTimestamp($trialEnd)));
        } catch (Throwable $throwable) {
            // Release the claim so that Stripe's retry sends the notice.
            Cache::forget($key);

            throw $throwable;
        }

        return $this->successMethod();
    }

    /**
     * Tell the owners a payment failed, once per invoice: every Stripe retry is
     * a new event id, so the invoice id is what is claimed. The first checkout
     * payment is left out, because the buyer is looking at the error already.
     *
     * Known limit: the claim is a cache entry, so clearing the cache can cause
     * one repeat notice. A repeat is harmless, and a table is not worth it.
     *
     * @param  array<string, mixed>  $payload
     */
    protected function handleInvoicePaymentFailed(array $payload): Response
    {
        $invoice = data_get($payload, 'data.object');
        $invoiceId = data_get($invoice, 'id');
        $customer = data_get($invoice, 'customer');
        $nextAttempt = data_get($invoice, 'next_payment_attempt');
        $organization = is_string($customer) ? $this->findOrganization($customer) : null;

        if (! is_string($invoiceId) || ! $organization instanceof Organization || $organization->trashed()
            || ! resolve(CurrentPlan::class)->billable($organization)
            || data_get($invoice, 'billing_reason') === 'subscription_create' || $this->invoiceIsOnSessionCheckout($payload)) {
            return $this->successMethod();
        }

        $recipients = $this->billingNoticeRecipients($organization);
        $key = $organization->cacheKey("payment-failed:{$invoiceId}");

        // Claimed before the send, so an overlapping delivery sends nothing.
        if ($recipients->isEmpty() || ! Cache::add($key, true, now()->addDays(self::PAYMENT_FAILED_NOTICE_DAYS))) {
            return $this->successMethod();
        }

        try {
            Notification::send($recipients, new PaymentFailedNotification(
                $organization->name,
                is_int($nextAttempt) ? CarbonImmutable::createFromTimestamp($nextAttempt) : null,
                $this->autoTopUpFailureLine($organization, $invoice),
            ));
        } catch (Throwable $throwable) {
            // Release the claim so that Stripe's retry sends the notice.
            Cache::forget($key);

            throw $throwable;
        }

        return $this->successMethod();
    }

    /**
     * Cashier's handling runs first; then the plan's AI credit is granted, once
     * per invoice id.
     *
     * @param  array<mixed>  $payload
     */
    protected function handleInvoicePaymentSucceeded(array $payload): Response
    {
        $response = parent::handleInvoicePaymentSucceeded($payload);
        $invoice = data_get($payload, 'data.object');
        $customer = data_get($invoice, 'customer');
        $organization = is_string($customer) ? $this->findOrganization($customer) : null;

        if (is_array($invoice) && $organization instanceof Organization) {
            /** @var array<string, mixed> $invoice */
            resolve(GrantPlanCredits::class)->handle($organization, $invoice);
            $this->settleAutoTopUp($organization, $invoice);
        }

        return $response;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function handleCheckoutSessionCompleted(array $payload): Response
    {
        $this->grantCreditPack($payload);

        return $this->successMethod();
    }

    /**
     * A delayed payment method settles later; the same grant, still once per
     * session id.
     *
     * @param  array<string, mixed>  $payload
     */
    protected function handleCheckoutSessionAsyncPaymentSucceeded(array $payload): Response
    {
        $this->grantCreditPack($payload);

        return $this->successMethod();
    }

    protected function getUserByStripeId($stripeId): ?Organization
    {
        return is_string($stripeId) ? $this->findOrganization($stripeId) : null;
    }

    /**
     * The mail line for a failed automatic top-up, which replaces the plan
     * wording: no credit was added and the setting is now off.
     */
    private function autoTopUpFailureLine(Organization $organization, mixed $invoice): ?string
    {
        return data_get($invoice, 'metadata.auto_top_up') === null
            ? null
            : Lang::string('ui.billing.credits.auto.failed_mail', ['organization' => $organization->name]);
    }

    /**
     * An invoice the automatic top-up created names its row in the metadata.
     * A paid one settles that row, whichever of the run and this event comes
     * first; an id that is not a row of this organization settles nothing.
     * `GrantPlanCredits` grants nothing for these `manual` invoices, so the
     * two never add up.
     *
     * @param  array<string, mixed>  $invoice
     */
    private function settleAutoTopUp(Organization $organization, array $invoice): void
    {
        $rowId = data_get($invoice, 'metadata.auto_top_up');
        $invoiceId = $invoice['id'] ?? null;

        if (! is_string($rowId) || ! Str::isUuid($rowId) || ! is_string($invoiceId)) {
            return;
        }

        $topUp = AiAutoTopUp::query()->find($rowId);

        if ($topUp instanceof AiAutoTopUp) {
            resolve(SettleAiAutoTopUp::class)->handle($organization, $topUp, $invoiceId);
        }
    }

    /**
     * The owners who are active here and not deactivated; with none, the
     * earliest such member, as Organization::stripeEmail() falls back.
     *
     * @return Collection<int, User>
     */
    private function billingNoticeRecipients(Organization $organization): Collection
    {
        $active = fn (): BelongsToMany => $organization->users()
            ->wherePivot('status', MembershipStatus::Active->value)
            ->where('users.is_active', true);

        $owners = $active()->whereIn('users.id', $organization->owners()->select('users.id'))->get();

        return $owners->isNotEmpty() ? $owners : $active()->oldest('organization_memberships.created_at')->limit(1)->get();
    }

    /**
     * Grant a paid pack's credit. Only a paid `payment` session counts; the pack
     * comes from the session metadata, the amount from config and the session
     * id is the idempotency reference.
     *
     * @param  array<string, mixed>  $payload
     */
    private function grantCreditPack(array $payload): void
    {
        $session = data_get($payload, 'data.object');
        $customer = data_get($session, 'customer');
        $sessionId = data_get($session, 'id');
        $key = data_get($session, 'metadata.credit_pack');

        if (data_get($session, 'mode') !== 'payment' || data_get($session, 'payment_status') !== 'paid' || ! is_string($customer) || ! is_string($sessionId) || ! is_string($key)) {
            return;
        }

        $organization = $this->findOrganization($customer);
        $pack = resolve(CreditPackCatalog::class)->find($key);

        if ($organization instanceof Organization && $pack !== null) {
            resolve(GrantAiCredits::class)->handle($organization, $pack->creditMicros, "pack:{$pack->key}", null, $sessionId);
        }
    }

    /**
     * @param  array<mixed>  $payload
     */
    private function organizationFor(array $payload): ?Organization
    {
        $type = data_get($payload, 'type');

        if (! is_string($type) || ! is_array(data_get($payload, 'data.object'))) {
            return null;
        }

        // On a customer event the object is the customer; on every other event
        // it names its customer.
        $customer = str_starts_with($type, 'customer.') && ! str_starts_with($type, 'customer.subscription.')
            ? data_get($payload, 'data.object.id')
            : data_get($payload, 'data.object.customer');

        return is_string($customer) ? $this->findOrganization($customer) : null;
    }

    private function findOrganization(string $stripeId): ?Organization
    {
        // The webhook names a Stripe customer, not an organization, so the
        // lookup has to cross organizations. An archived organization still
        // owns its subscription, hence withTrashed.
        return RowSecurity::bypass(
            fn (): ?Organization => Organization::withTrashed()->where('stripe_id', $stripeId)->first(),
        );
    }
}
