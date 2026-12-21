---
title: Billing core
status: current
supersedes: []
code_refs:
    - app/Billing/BillingGateway.php
    - app/Billing/CashierBillingGateway.php
    - app/Http/Controllers/StripeWebhookController.php
    - app/Http/Middleware/EnsureStripeWebhookConfigured.php
    - bootstrap/app.php
    - routes/web.php
    - app/Listeners/RecordBillingEvent.php
    - app/Http/Middleware/EnsureOrganizationInGoodStanding.php
    - app/Actions/ResolveBillingStanding.php
    - app/Enums/BillingStanding.php
    - config/billing.php
    - app/Jobs/SyncOrganizationSubscription.php
    - app/Models/Organization.php
    - app/Console/Commands/PurgeArchivedOrganizationsCommand.php
    - tests/Support/FakeBillingGateway.php
    - tests/Support/FakeStripeHttpClient.php
    - config/cashier.php
updated: 2026-12-21
---

# Billing core

The organization is the Stripe customer: `app/Models/Organization.php` uses
Cashier's `Billable`, with the owner's email and the organization name as the
customer's. This page covers the keys, the webhook, the audit entries, what
archive, restore and purge do to a subscription, and how it is tested offline.
Pages and checkout come later; the plan catalog is separate.

## Keys

All optional. `.env.example` leaves `STRIPE_KEY`, `STRIPE_SECRET`,
`STRIPE_WEBHOOK_SECRET` and `CASHIER_CURRENCY` blank, and `config/cashier.php`
reads them. With them blank the application boots, the webhook route answers 404
and nothing calls Stripe.

## The webhook

`billing.webhook` is `POST /stripe/webhook`, declared in `routes/web.php`.

- `app/Http/Middleware/EnsureStripeWebhookConfigured.php` answers 404 unless both
  `STRIPE_WEBHOOK_SECRET` and `STRIPE_SECRET` are set. Cashier's controller attaches its
  signature check only when a secret is set, so the route cannot exist unsigned.
- A missing, forged or stale signature is a 403
  (`STRIPE_WEBHOOK_TOLERANCE`, 300 seconds by default).
- `app/Http/Controllers/StripeWebhookController.php` remembers each Stripe event id
  under `stripe-event:<id>` for 24 hours; a replay is acknowledged and not processed.
- The customer maps to an organization inside `RowSecurity::bypass`, archived
  organizations included, and the handler then runs as that organization. An
  unknown customer is acknowledged and ignored.
- CSRF is exempt for the path `stripe/webhook` only (`bootstrap/app.php`).

`invoice.payment_failed` has no Cashier handler, so the controller adds one that
changes nothing and counts as handled, which lets the audit listener see it.

## Audit entries

`app/Listeners/RecordBillingEvent.php` listens to Cashier's `WebhookHandled`. For
subscription created, updated and deleted and for invoice payment failed and
succeeded it writes one `audit` entry (`billing_event`) on the organization with
the event type, price id, status and quantity. It never stores the payload,
customer id, email or card data. It also forgets `$organization->cacheKey('plan')`
and `$organization->cacheKey('standing')`.

## Payment standing

`app/Actions/ResolveBillingStanding.php` reads the organization's newest
subscription and returns a `app/Enums/BillingStanding.php` case, cached 60 s
under `$organization->cacheKey('standing')`. Billing off, an exempt personal
organization and no subscription are Good, as is every healthy status and a
cancellation that has not reached `ends_at`. `past_due` and `incomplete` are
Grace for `billing.past_due_grace_days` (`config/billing.php`, 7), then
Restricted; `unpaid` and `incomplete_expired` are Restricted at once.

`app/Http/Middleware/EnsureOrganizationInGoodStanding.php` enforces it. It runs
after `ResolveOrganization` in the web group and inside the `/api/v1` group
(`bootstrap/app.php`). A restricted organization can read; a write on the API
is a 402 with `code: billing_restricted`, and a write on the web redirects to
`settings/billing`. `settings/billing`, `stripe/webhook`, `logout` and `user`
(account deletion) stay open. Impersonation is unaffected: it is read-only
already.

The Stripe payload carries no "past due since" time, so the grace clock starts
at the subscription row's last update (created time for `incomplete`). A later
non-status update, such as a seat change, restarts it. Storing `past_due_since`
is the upgrade.

## Archive, restore, purge

- Archiving an organization with a Stripe customer queues
  `app/Jobs/SyncOrganizationSubscription.php` after the commit, which cancels the
  subscription at the end of the paid period.
- Restoring queues the same job to resume it, which Stripe allows only while the
  grace period runs.
- `organizations:purge-archived` cancels the subscription at once before the force
  delete. This call is not queued: the organization is gone by the time a job
  would run, and a Stripe failure stops the purge so the next run retries it.

All three skip Stripe unless keys are set and the organization has a customer
(`Organization::billsThroughStripe()`).

## Testing offline

Outgoing calls go through `app/Billing/BillingGateway.php`. Tests bind
`tests/Support/FakeBillingGateway.php`. The Cashier adapter is covered with
`tests/Support/FakeStripeHttpClient.php`, which replaces stripe-php's HTTP client
through `ApiRequestor::setHttpClient()` (present in the installed version). No
test needs a network or a Stripe key.

Not documented here: a live contract test against Stripe's test mode.
