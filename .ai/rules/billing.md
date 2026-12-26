---
paths:
    - "app/Billing/**"
    - "app/Http/Controllers/StripeWebhookController.php"
    - "app/Http/Middleware/EnsureStripeWebhookConfigured.php"
    - "app/Listeners/RecordBillingEvent.php"
    - "app/Http/Middleware/EnsureOrganizationInGoodStanding.php"
    - "app/Actions/ResolveBillingStanding.php"
    - "app/Jobs/SyncOrganizationSubscription.php"
    - "config/cashier.php"
    - "config/billing.php"
    - "app/Models/Subscription*.php"
    - "app/Http/Controllers/OrganizationBilling*Controller.php"
    - "app/Http/Controllers/Concerns/ResolvesBillableOrganization.php"
    - "app/Actions/StartBillingCheckout.php"
    - "app/Actions/OpenBillingPortal.php"
    - "app/Actions/StartCreditPackCheckout.php"
    - "app/Actions/GrantPlanCredits.php"
    - "app/Billing/CreditPack*.php"
    - "app/Http/Requests/StartCreditPackCheckoutRequest.php"
    - "app/Actions/GrantTrialCredits.php"
    - "app/Notifications/TrialEndingNotification.php"
    - "app/Notifications/PaymentFailedNotification.php"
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

## Seat counts come from `PlanSeatGuard`

Seat counts come from `PlanSeatGuard`; never count memberships by hand. It owns what a seat is (active member of an active user, plus a pending invitation) and takes the organization row lock, so a caller wraps its check and its write in one transaction.

## A plan comes from `CurrentPlan`, never from the subscriptions table

Plans live in `config/billing.php`. Ask `App\Billing\CurrentPlan::for($organization)`; never read `subscriptions` to decide a plan. A feature resolves through `KnownFeatures::enabledFor` (override, then plan, then `config/features.php`), so add it to the plan's `features` map instead of branching on a plan key. The plan is cached 60 s under `$organization->cacheKey('plan')`, which the webhook listener forgets by that name. Billing disabled, or a personal organization, means `default_plan`.

The one exception is `App\Billing\RevenueCalculator`, which reads every organization's subscriptions for the platform revenue page and the daily snapshot. It still resolves the plan through `PlanCatalog::lineFor`, and filters status itself.

## Trial eligibility comes from `TrialEligibility`

Trial eligibility comes from `TrialEligibility` (`app/Billing/TrialEligibility.php`): one trial per organization, only before its first `subscriptions` row. Never work it out elsewhere. A trial's AI credit comes from `GrantTrialCredits`, never from the zero-subtotal first invoice.

## Return URLs are named routes, never request input

`success_url`, `cancel_url` and the portal's `return_url` are `route('organization-billing.show')`, built in `OrganizationBillingController`. Never pass a request value to Stripe as an address.

## A payment standing comes from `ResolveBillingStanding`

Ask `App\Actions\ResolveBillingStanding` for Good, Grace or Restricted; never read a subscription status to decide it. A restricted organization is read-only through `EnsureOrganizationInGoodStanding`, which keeps billing, sign-out, the webhook and every person-level write (switching or leaving an organization, password, profile, two-factor, impersonation exit) open. A new person-level route goes in its `OPEN_ROUTES`.

## A plan-gated entry point checks `Feature::active`

A plan-gated entry point checks `Feature::active`; pages 404, the API returns `plan_feature_unavailable` (`app/Http/Controllers/Api/ResourceWriteController.php`). Gate the creating action only: what exists before a downgrade keeps working. Turning a feature off for a plan goes in `config/billing.php`, never a branch on a plan key.

## A credit grant from Stripe carries its Stripe id as `external_reference`

A credit grant from Stripe carries its Stripe id as `external_reference` (`in_…` for a plan invoice, `cs_…` for a pack session); never grant without it. `GrantAiCredits` returns the existing row for a repeated reference, which is what makes a replayed event grant once. A pack grants only for a paid `payment` session.

## Stripe Tax has one switch, `billing.tax.enabled`

It calls `Cashier::calculateTaxes()` in `AppServiceProvider`, and `Cashier::$calculatesTaxes` is what the adapter reads; do not add a second flag or a tax-ID key. Every Checkout the adapter starts sends `customer_update.address=auto` when it is on and nothing extra when it is off. The static is reset before each test in `tests/Pest.php`.

## Usage is reported from frozen windows, never from a live count

`ReportOrganizationUsage` writes a `usage_reports` row per window and sends its id as the Stripe event identifier; a retry sends the same id, quantity and timestamp, and a row whose first attempt is more than 23 hours old is abandoned, never resent. Never send a count that was not stored first, never report the hour in progress, and never read a plan from a usage line: `PlanCatalog` finds the plan line by price.

## A payment-failed notice is claimed per invoice id

Stripe retries a failed invoice under new event ids, so the `stripe-event:` key does not dedupe it. `StripeWebhookController` claims `$organization->cacheKey("payment-failed:{$invoiceId}")` for 90 days before it sends, and releases the claim when the send throws. The notification carries a name and a date only, never Stripe data. Its `database` channel runs on the `sync` connection so the row is stamped with the webhook's organization; never queue it.

## An automatic top-up commits its row before Stripe hears anything

`RunAiAutoTopUp` writes the pending `ai_auto_top_ups` row under the organization row lock, and every Stripe call carries a key built from that row id; never send a call without one. A row whose first attempt is more than 23 hours old is voided or settled, never resent. The credit is granted only by `SettleAiAutoTopUp`, with the invoice id as `external_reference`. A stop switches the setting off and a person agrees again; only an `active` subscription qualifies, so never widen it to `past_due`. The switch is `billing.auto_top_up.enabled`, off by default.
