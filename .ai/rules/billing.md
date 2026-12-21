---
paths:
    - "app/Billing/**"
    - "app/Http/Controllers/StripeWebhookController.php"
    - "app/Http/Middleware/EnsureStripeWebhookConfigured.php"
    - "app/Listeners/RecordBillingEvent.php"
    - "app/Jobs/SyncOrganizationSubscription.php"
    - "config/cashier.php"
---

# Billing

## Never log a Stripe key, payload or card data

The Stripe secret, the webhook signing secret, an event payload and anything about a card stay out of logs, audit entries, exceptions and test output. An audit entry for a billing event holds the type, the price id, the status and the quantity, nothing else (`app/Listeners/RecordBillingEvent.php`).

## The webhook route exists only with a secret

`POST /stripe/webhook` (`billing.webhook`) answers 404 until both `STRIPE_WEBHOOK_SECRET` and `STRIPE_SECRET` are set, because Cashier checks a signature only when a secret is configured. An unsigned route must never exist. The CSRF exception names that one path and no pattern.

## Stripe is reached through `BillingGateway` only

No other class calls Cashier's Stripe methods for an outgoing request. A test binds `Tests\Support\FakeBillingGateway`, or swaps stripe-php's HTTP client with `Tests\Support\FakeStripeHttpClient` to cover the adapter; no test reaches the network.

## A webhook runs as the organization that owns the customer

The customer-to-organization lookup runs inside `RowSecurity::bypass` with `withTrashed()`, then the handler runs inside `OrganizationContext::runAs`. Never widen the bypass around the handler.
