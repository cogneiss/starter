---
name: billing
description: "Use when touching billing in this starter kit: the organization as Cashier's billable, the Stripe webhook at /stripe/webhook, App\\Billing\\BillingGateway and its Cashier adapter, the billing audit entries, or the archive, restore and purge behaviour of a subscription. Covers the webhook that exists only with a signing secret, replay protection, running a handler as the organization that owns the Stripe customer, faking the gateway and Stripe's HTTP client offline, and adding a plan. A mistake here bills the wrong organization or exposes a key, so read it before editing."
license: MIT
metadata:
    author: cogneiss
---

# Billing

The organization is the Stripe customer. With blank Stripe keys the whole layer
is inert: the webhook route is 404 and no code path calls Stripe.

## Add a call to Stripe

1. Add the method to `app/Billing/BillingGateway.php`, implement it in
   `app/Billing/CashierBillingGateway.php` (subscription type `default`) and in
   `tests/Support/FakeBillingGateway.php`.
2. Cover the adapter offline: `FakeStripeHttpClient::install()` in a test
   returns canned Stripe JSON and records the requests. Uninstall it in `afterEach`.
3. Call it from an action or a queued job that runs inside
   `OrganizationContext::run`, after the commit. Guard it with
   `$organization->billsThroughStripe()` so blank keys make no call.

## Test a webhook

Build the event with `Tests\Support\StripePayloads::event()`, sign it with
`StripePayloads::headers()` and post it to `route('billing.webhook')` with a
test signing secret in `config('cashier.webhook.secret')`. Assert the three
failures: no signature, a forged signature and a replayed event id.

## Handle a new event type

Add `handle<EventName>` to `app/Http/Controllers/StripeWebhookController.php`
(Cashier dispatches by name), add the type to `RecordBillingEvent::AUDITED` if it
needs an audit entry, and keep the entry to type, price, status and quantity.

## Add a plan

Add an entry to `plans` in `config/billing.php` with its Stripe price ids from
env, `amounts` (per-seat list price in micros, shown on `/pricing`; blank is
unknown), seats, `features`, `api_rate_tier`, `ai_credit_micros` and `trial_days`
(null for no trial, else 3 or more; `ai_credit_micros.trial` overrides the
prorated trial credit). `App\Billing\TrialEligibility` decides who gets the
trial.

## Turn on Stripe Tax

1. Do the dashboard steps in `wiki/operations/ops-billing.md` ("Tax") first:
   register for Stripe Tax and set `tax_behavior` on every price the kit sells.
2. Set `BILLING_TAX_ENABLED=true` (`billing.tax.enabled` in `config/billing.php`).
   That is the only switch; `.ai/rules/billing.md` says why there is no second one.
3. A new Checkout call in the adapter needs no tax code of its own. Assert its
   request with the switch on and off, as `tests/Feature/Billing/TaxTest.php` does.

## Add a meter

1. Implement `App\Billing\UsageMeter` (count of a window, start inclusive, end
   exclusive, scoped to the bound organization) and add a `meters` entry in
   `config/billing.php` with its `event_name` env key and `source` class.
2. Give each plan that bills it a `metered_prices.<meter>` entry per interval, and
   add the three env keys to `.env.example` above `BILLING_TAX_ENABLED=false`.
3. Test it as `tests/Feature/Billing/UsageReportTest.php` does: bind
   `FakeBillingGateway`, assert quantity, identifier and a retry with the same
   identifier. Usage is never read from Stripe and never sent twice for one window.

## Change the automatic top-up

1. Read `wiki/operations/ops-billing.md` ("Automatic top-up") and the docblock of
   `app/Actions/RunAiAutoTopUp.php`, which names the known limits.
2. A new stop reason is a case of `AiAutoTopUpStop`, a line in `lang/<locale>/ui.php`
   under `billing.credits.auto.stopped`, and a branch in `qualify` or the send path.
   `tests/Feature/Billing/AutoTopUpPageTest.php` fails until every locale has its copy.
3. Test a new Stripe call as `tests/Feature/Billing/AutoTopUpChargeTest.php` does,
   with `FakeBillingGateway`, and assert that a replay with the same keys
   changes nothing. Add a line to "Before switching on" for what only Stripe can prove.

