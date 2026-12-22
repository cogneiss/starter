<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\GrantAiCredits;
use App\Actions\GrantPlanCredits;
use App\Actions\GrantTrialCredits;
use App\Billing\CreditPackCatalog;
use App\Models\Organization;
use App\Notifications\TrialEndingNotification;
use App\Support\OrganizationContext;
use App\Support\RowSecurity;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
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
     * AI credit, once per subscription id.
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
     * Tell the owners the trial is about to end, once per subscription.
     *
     * @param  array<string, mixed>  $payload
     */
    protected function handleCustomerSubscriptionTrialWillEnd(array $payload): Response
    {
        $customer = data_get($payload, 'data.object.customer');
        $subscriptionId = data_get($payload, 'data.object.id');
        $trialEnd = data_get($payload, 'data.object.trial_end');
        $organization = is_string($customer) ? $this->findOrganization($customer) : null;

        if (! $organization instanceof Organization || ! is_string($subscriptionId) || ! is_int($trialEnd)
            || Cache::has($organization->cacheKey("trial-ending:{$subscriptionId}"))) {
            return $this->successMethod();
        }

        Notification::send(
            $organization->owners()->get(),
            new TrialEndingNotification($organization->name, CarbonImmutable::createFromTimestamp($trialEnd)),
        );

        // Written after the send: a failed send is retried by Stripe.
        Cache::put($organization->cacheKey("trial-ending:{$subscriptionId}"), true, now()->addDays(self::TRIAL_NOTICE_DAYS));

        return $this->successMethod();
    }

    /**
     * Invoice failures need no Cashier state change, but they are audited like
     * the rest, so they count as handled.
     *
     * @param  array<string, mixed>  $payload
     */
    protected function handleInvoicePaymentFailed(array $payload): Response
    {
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
