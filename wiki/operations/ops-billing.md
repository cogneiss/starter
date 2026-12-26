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
    - app/Actions/ReportOrganizationUsage.php
    - app/Console/Commands/ReportUsageCommand.php
    - app/Billing/UsageMeter.php
    - app/Billing/ApiRequestMeter.php
    - app/Models/UsageReport.php
    - app/Policies/UsageReportPolicy.php
    - tests/Feature/Billing/UsageReportTest.php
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
    - app/Http/Controllers/OrganizationBillingController.php
    - app/Http/Controllers/OrganizationBillingCheckoutController.php
    - app/Http/Controllers/OrganizationBillingPortalController.php
    - app/Http/Controllers/Concerns/ResolvesBillableOrganization.php
    - app/Data/BillingSummaryData.php
    - app/Actions/StartBillingCheckout.php
    - app/Actions/OpenBillingPortal.php
    - app/Policies/OrganizationPolicy.php
    - app/Billing/CreditPackCatalog.php
    - app/Actions/StartCreditPackCheckout.php
    - app/Actions/GrantPlanCredits.php
    - app/Actions/GrantTrialCredits.php
    - app/Billing/TrialEligibility.php
    - app/Notifications/TrialEndingNotification.php
    - app/Notifications/PaymentFailedNotification.php
    - app/Http/Controllers/OrganizationBillingCreditPackController.php
    - tests/Feature/Billing/CreditPackTest.php
    - resources/js/pages/organization-billing/show.tsx
    - app/Billing/PlanSeatGuard.php
    - app/Billing/StripeSeatSync.php
    - app/Console/Commands/SyncSeatsCommand.php
    - app/Contracts/SeatGuard.php
    - app/Contracts/UnlimitedSeatGuard.php
    - app/Contracts/NullSeatSync.php
    - app/Data/SeatUsageData.php
    - app/Data/BillingPlanData.php
    - app/Data/BillingStandingData.php
    - app/Policies/SubscriptionPolicy.php
    - app/Http/Requests/StartBillingCheckoutRequest.php
    - app/Billing/AGENTS.md
    - app/Providers/AppServiceProvider.php
    - tests/Feature/Billing/TaxTest.php
    - config/billing.php
    - app/Billing/RevenueCalculator.php
    - app/Actions/CaptureRevenueSnapshot.php
    - app/Http/Controllers/Admin/AdminRevenueController.php
    - vendor/laravel/cashier/src/Concerns/ManagesCustomer.php
    - vendor/laravel/cashier/src/Invoice.php
    - vendor/laravel/cashier/src/SubscriptionBuilder.php
    - app/Actions/SummarizeRevenue.php
    - app/Console/Commands/SnapshotRevenueCommand.php
    - app/Models/RevenueSnapshot.php
    - app/Data/BillingRevenueData.php
    - app/Data/BillingRevenuePointData.php
    - app/Actions/RunAiAutoTopUp.php
    - app/Actions/UpdateAiAutoTopUp.php
    - app/Actions/SettleAiAutoTopUp.php
    - app/Models/AiAutoTopUpSetting.php
    - app/Enums/AiAutoTopUpStop.php
    - app/Console/Commands/AutoTopUpCommand.php
    - tests/Feature/Billing/AutoTopUpChargeTest.php
updated: 2026-12-27
---

# Billing core

The organization is the Stripe customer: `app/Models/Organization.php` uses
Cashier's `Billable`, with the owner's email and the organization name as the
customer's. This page covers the keys, the webhook, the audit entries, what
archive, restore and purge do to a subscription, and how it is tested offline.
The settings page, checkout and portal are below; the plan catalog is separate.

`app/Billing` likewise carries a generated `app/Billing/AGENTS.md` pointing at
`.ai/rules/billing.md` and the `org-access` skill.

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

`invoice.payment_failed` has no Cashier handler, so the controller adds one. It changes
no Cashier state; it queues `app/Notifications/PaymentFailedNotification.php` to the same
recipients as the trial notice, once per invoice id (claimed for 90 days under the
organization's cache key, which outlasts Smart Retries). A first checkout payment
(`subscription_create` or an on-session checkout), an archived organization and an
organization billing does not apply to (`CurrentPlan::billable`) send nothing. The in-app
row is written on the `sync` connection (`viaConnections`), inside the webhook's
organization context, because a queue worker has none and the row would carry no
`organization_id`; only the mail is queued. Owners may switch the mail and the in-app notice off separately. The handler
counts as handled either way, so the audit listener still writes one entry per event.

The trial-ending notice does not ask `CurrentPlan::billable`, so it is still
sent to an exempt personal organization, or when `billing.enabled` is set to
false in `config/billing.php` while both Stripe secrets remain. The
payment-failed notice is not sent in either case
(`app/Http/Controllers/StripeWebhookController.php`). A blank `STRIPE_SECRET`
stops both, because the webhook route then answers 404
(`app/Http/Middleware/EnsureStripeWebhookConfigured.php`).

## Events to subscribe

In the Stripe dashboard the webhook endpoint needs these events, all handled in
`app/Http/Controllers/StripeWebhookController.php`: `customer.subscription.created`,
`customer.subscription.updated`, `customer.subscription.deleted`,
`customer.subscription.trial_will_end` (queues
`app/Notifications/TrialEndingNotification.php` to every holder of a protected role
who has an active membership and is not deactivated, or to the earliest such
member when there is no such holder; once per subscription and trial end, claimed
for 7 days under the organization's cache key; no mail is sent when the subscription ends at or before the trial end;
a created event that is `trialing` also grants trial AI credit, once per
organization, `app/Actions/GrantTrialCredits.php`, see [[domains/billing-plans]]),
`customer.updated`, `customer.deleted`, `invoice.payment_succeeded` (also grants the
plan's AI credit via `app/Actions/GrantPlanCredits.php`, for a create, a cycle, or an
update invoice with a positive non-proration line such as a monthly-to-yearly switch;
seat-change prorations grant nothing), `invoice.payment_failed`, `checkout.session.completed` and
`checkout.session.async_payment_succeeded` (both grant a paid credit pack).

Env keys in `.env.example`, read by `config/billing.php`: `BILLING_PRO_TRIAL_DAYS`, `STRIPE_PRICE_PRO_MONTHLY`,
`STRIPE_PRICE_PRO_YEARLY`, `BILLING_PRO_AMOUNT_MICROS_MONTHLY` and `_YEARLY` (the
per-seat list price shown on `/pricing`, in micros; change them whenever the
Stripe price changes, because nothing compares the two), `STRIPE_PRICE_AI_PACK_SMALL` and `STRIPE_PRICE_AI_PACK_LARGE`
(a pack with a blank price is hidden and cannot be bought), plus the optional
`BILLING_PRO_AI_CREDIT_MICROS_MONTHLY` and `_YEARLY`.

## Credit packs

`organization-billing.credit-pack` (`POST settings/billing/credit-packs`, declared in
`routes/web.php`) runs `app/Actions/StartCreditPackCheckout.php`, which asks
`BillingGateway::paymentCheckoutUrl` for a payment-mode Checkout carrying the pack key as
session metadata and writes a `billing_pack_checkout_started` audit entry. The return
URLs are the billing page's named route. The webhook grants the credit only for a session
whose `mode` is `payment` and `payment_status` is `paid`, with the session id as the
ledger reference; `tests/Feature/Billing/CreditPackTest.php` covers the paths.

## Automatic top-up

An organization can let the app buy a credit pack when its AI balance runs low.
It is off for the whole platform until `BILLING_AI_AUTO_TOP_UP=true`
(`billing.auto_top_up.enabled` in `config/billing.php`, default off), and
`billing:auto-top-up` (`app/Console/Commands/AutoTopUpCommand.php`) sweeps every
five minutes (`routes/console.php`).

**Consent.** An owner turns it on from the billing page
(`app/Actions/UpdateAiAutoTopUp.php`). The action stores who agreed, when, and to
which `terms_version`, and refuses without a Stripe customer or an active
subscription. A setting whose consenting person has left, been deactivated or
lost the right to bill stops with `consent_missing`.

**Active subscriptions only.** `Organization::hasActiveSubscription` is true only
for the Stripe status `active`. The sweep asks it on every run, whatever the
balance, so a renewal that goes `past_due` switches the setting off with
`subscription_inactive`. Paying the invoice does not switch it back on: the owner
has to agree again, which records fresh consent.

**Limits.** The organization picks a balance from `thresholds_micros`, a pack, and
a monthly limit (default 3). The effective limit is the lower of that and the
platform maximum `max_per_month` (10). A pack whose credit is below the chosen
threshold stops with `threshold_above_credit`, since it would charge again at
once.

**One charge per attempt.** `app/Actions/RunAiAutoTopUp.php` commits a pending
`ai_auto_top_ups` row before Stripe hears anything. Every Stripe call carries a key
built from the row id, so a retry after a crash repeats nothing. The credit is
granted once, by `app/Actions/SettleAiAutoTopUp.php`, whatever the order of
events. Stripe drops a key after 24 hours, so a row whose first attempt is older
than 23 hours is never sent again: its invoice is voided, or settled if it turns
out to be paid.

**Stop reasons and notices.** Every stop switches the setting off and writes
the reason in `disabled_reason` (`app/Enums/AiAutoTopUpStop.php`):

| Reason | Meaning | Mail text |
| --- | --- | --- |
| `payment_refused` | Stripe refused the card, or it needs the customer (3D Secure) | failed charge |
| `card_missing` | No default card | failed charge |
| `pack_unavailable` | The pack has no price | failed charge |
| `unconfirmed` | An invoice was never confirmed and was voided | failed charge |
| `consent_missing` | The person who agreed no longer qualifies | stopped, nothing charged |
| `subscription_inactive` | The subscription is not `active` | stopped, nothing charged |
| `threshold_above_credit` | Threshold above the pack's credit | stopped, nothing charged |
| `no_longer_due` | An attempt's reason only: the setting was already off or the balance refilled | none |

The active owners are mailed once per stop (the earliest active member when
there is no owner), by `PaymentFailedNotification`. The claim is a cache entry.

**Known limit: price changes.** The credit is frozen on the row and the price is
not. A pack that gets a new price with the same credit after the claim is charged
at the new price. Upgrade path: store the price id on the row, a schema change.
The same docblock in `app/Actions/RunAiAutoTopUp.php` names two more: the balance
can pass zero between two sweeps, and a refund in Stripe does not take the credit
back.

### Before switching on

Do each of these in Stripe test mode first. None of them is covered by a test
that reaches Stripe, because no test does.

1. Deleting a draft invoice removes its invoice item, so no later invoice bills it.
2. Deleting an item of a just-finalized invoice, or a finalized draft, is refused.
3. Paying an invoice that customer balance already paid grants the credit once.
4. A card that asks for 3D Secure off session comes back as a refusal and stops
   the setting with `payment_refused`, not as a thrown 400.
5. Voiding an invoice while a payment is processing ends in one outcome, never
   a charge and a void.
6. Replaying the keys after a crash between the steps gives one invoice, one item
   and one charge.
7. Two real workers on Postgres give one charge, one stop and one notice.

Then set `BILLING_AI_AUTO_TOP_UP=true`.

## Tax

Off by default. `BILLING_TAX_ENABLED=true` (`config/billing.php`, `tax.enabled`) makes
`app/Providers/AppServiceProvider.php` call `Cashier::calculateTaxes()`. The
subscription Checkout and the credit-pack Checkout then send:

- `automatic_tax[enabled]`, `tax_id_collection[enabled]`,
  `billing_address_collection=required` and `customer_update[name]=auto`, all from
  Cashier. Cashier ties tax ID collection to tax calculation, so there is no second
  switch.
- `customer_update[address]=auto`, from `app/Billing/CashierBillingGateway.php`. The
  organization is already a Stripe customer at Checkout, and Stripe uses the address
  given in the session for tax only when told to save it.

With the switch off neither request carries any of these fields
(`tests/Feature/Billing/TaxTest.php`). The application stores no address or tax ID,
and the billing page shows none.

Do these in the Stripe dashboard; the kit does none of them:

- Register for Stripe Tax.
- Set `tax_behavior` (exclusive or inclusive) on every price the kit sells.
- Turn on address and tax ID editing in the customer portal configuration, so an
  organization can change them later.

Not checked, because no test reaches Stripe: what Stripe does with a price that has
no `tax_behavior`, and whether tax applies to the proration invoices of a seat
quantity change. Both need a run with a test-mode key.

## Tax beyond Stripe Tax

What ships is Stripe Tax at Checkout, behind `BILLING_TAX_ENABLED` (above). The
rest is yours to add. None of these steps were run here.

### Tax-exempt customers and reverse charge

Stripe keeps an exemption status on the customer. Cashier reads it with
`isTaxExempt()` and `reverseChargeApplies()` on the billable model and on an
invoice (`vendor/laravel/cashier/src/Concerns/ManagesCustomer.php`,
`vendor/laravel/cashier/src/Invoice.php`).

1. Set the status from a platform-admin action, not from organization input:
   `$organization->updateStripeCustomer(['tax_exempt' => 'exempt'])`, or
   `'reverse'` for reverse charge. The organization must already be a Stripe
   customer.
2. Put the reverse-charge wording your jurisdiction requires on the invoice. Where
   Stripe lets you set that wording is not documented here.

### Manual tax rates

1. Create the rates in the Stripe dashboard.
2. Override `taxRates()` on `app/Models/Organization.php` to return their ids for
   that organization. Cashier then sends them as
   `subscription_data.default_tax_rates` on subscription Checkout
   (`vendor/laravel/cashier/src/SubscriptionBuilder.php`). `priceTaxRates()` does
   the same per price.
3. The credit-pack Checkout does not read either method. Pass the rates on its line
   item in `app/Billing/CashierBillingGateway.php`; the Stripe field for that is
   not documented here.

Keep `BILLING_TAX_ENABLED` off while you use manual rates. What Stripe does when a
request carries both is not documented here.

### Tax IDs in the application

Checkout collects a tax ID when Stripe Tax is on, and the app shows none.
`$organization->taxIds()` lists the ids Stripe holds, and `createTaxId()` and
`deleteTaxId()` change them (`ManagesCustomer.php`). Put them on the billing page
behind the `billing.manage` gate, and do not write them to logs or audit entries.

### What to test

- Extend `tests/Feature/Billing/TaxTest.php` with `tests/Support/FakeStripeHttpClient.php`:
  an organization with a manual rate sends it, one without sends none.
- Only a platform admin can change the exemption status.
- A member without `billing.manage` cannot read tax IDs.
- In Stripe test mode, check one invoice for each exemption status.

## Audit entries

`app/Listeners/RecordBillingEvent.php` listens to Cashier's `WebhookHandled`. For
subscription created, updated, deleted and trial ending, for invoice payment failed and
succeeded and for a completed or async-paid checkout session it writes one `audit` entry (`billing_event`) on the organization with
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
`settings/billing`. `settings/billing`, `stripe/webhook`, `logout`, `user`
(account deletion) and `broadcasting/auth` stay open, and so does every write that
belongs to the person rather than the organization, matched by route name
(`OPEN_ROUTES` in the middleware): switching, leaving, joining or creating an
organization, accepting an invitation, ending an impersonation, password, profile,
avatar, two-factor, passkeys, browser sessions, locale and notifications. A member
of a restricted organization can therefore always get out of it. Impersonation is
otherwise unaffected: it is read-only already.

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

## Settings page, checkout and portal

`organization-billing.show` is `GET /settings/billing`, declared in
`routes/web.php` and served by `app/Http/Controllers/OrganizationBillingController.php`;
the two hops to Stripe are `OrganizationBillingCheckoutController` and
`OrganizationBillingPortalController` (one `store` each, since a controller stays
at the CRUD verbs), sharing the two gates through
`app/Http/Controllers/Concerns/ResolvesBillableOrganization.php`.

- **Who sees it.** Two gates: the organization is the caller's and the caller holds
  `billing.manage` (`app/Policies/OrganizationPolicy.php`, `manageBilling`). Billing
  switched off, or a personal organization while `billing.exempt_personal` is true,
  is a 404 (`CurrentPlan::billable`, `app/Billing/CurrentPlan.php`). The settings
  navigation hides the link on the same condition through the shared
  `organization.billing_enabled` flag (`app/Data/OrganizationData.php`).
- **Data objects.** `app/Data/BillingPlanData.php` lists each plan a checkout can
  start (key, name, seats, which intervals have a price, the trial days and
  whether this organization may still use them; the Stripe price ids never leave
  the server). `app/Data/BillingStandingData.php` is the shared
  `billing_standing` prop the read-only banner reads.
- **What it shows.** `app/Data/BillingSummaryData.php`: plan, Stripe status, seats in
  use against the plan's included and maximum seats, card brand and last four, the
  end date of a cancelled subscription, the trial end date while trialing, and the grace-period, past-due and trial flags.
  Seats in use come from `PlanSeatGuard::used()` (active members plus pending
  invitations), the same number the invite page shows. No renewal date is shown: the schema stores no period
  end, so the portal is where the next invoice date lives.
- **Checkout.** `organization-billing.checkout` takes a plan key and an interval.
  Only a plan with a Stripe price can be chosen
  (`app/Http/Requests/StartBillingCheckoutRequest.php`). `app/Actions/StartBillingCheckout.php`
  refuses an organization with an open subscription (any status but canceled or
  incomplete_expired, see `Organization::hasOpenSubscription`; the page then offers
  the portal) and a plan with fewer seats than `PlanSeatGuard::used()`, asks the
  gateway for the hosted Checkout URL with one seat per active member (at least
  one) and redirects there. A downgrade therefore never removes anyone.
- **Portal.** `organization-billing.portal` runs `app/Actions/OpenBillingPortal.php`,
  which needs an existing Stripe customer.
- **Return addresses.** Success, cancel and portal return all use
  `route('organization-billing.show')`; nothing from the request reaches Stripe.
- **Audit.** `billing_checkout_started` (plan, interval, quantity) and
  `billing_portal_opened` (nothing), on the organization, with the member as causer.
  The Stripe URL is never stored.

The page itself is `resources/js/pages/organization-billing/show.tsx`; strings are in
the `billing` key of `lang/en/ui.php` and `lang/nl/ui.php`.

A `Subscription` row is never read as a record of its own: `app/Policies/SubscriptionPolicy.php`
is empty, so every ability is denied, and access opens only through the billing
page's `billing.manage` gate.

## Metered usage

Off until a meter's event name (`STRIPE_METER_API_REQUESTS`) and a plan's usage
price (`STRIPE_PRICE_PRO_API_REQUESTS_MONTHLY`, `_YEARLY`) are set; then Checkout
adds the usage price as a second line with no quantity. Checkout cannot mix
intervals, so a yearly plan needs a yearly usage price, and without one a yearly
customer is not charged for usage. Cashier's portal cannot change the plan of a
subscription with a usage line; the customer can still cancel and update the card.
`PlanCatalog` finds the plan line by price, so a usage line in front of it never
decides the plan, the seat quantity or the credit grant.

`billing:report-usage` (`app/Console/Commands/ReportUsageCommand.php`) runs
hourly at minute 5 over every organization with a subscription, archived ones
included, and calls `app/Actions/ReportOrganizationUsage.php`. For each meter:

1. Rows neither confirmed nor abandoned are settled first, whatever became of the
   subscription, the usage item or the event name since. They are sent again with
   their stored id, quantity and timestamp. Stripe dedupes an identifier for 24
   hours, so a row whose first attempt is more than 23 hours old is marked
   abandoned and reported once, and the run exits non-zero. Without an event name
   a row cannot be sent, but it still ages out. An operator settles an abandoned
   row by hand from the row and the meter's event summary in Stripe. Stripe does
   not drop a repeated identifier silently: it answers 400 `duplicate_meter_event`,
   which `CashierBillingGateway::reportUsage` takes as success, because the first
   call arrived.
2. New windows open only for an `active` or `past_due` `default` subscription
   that holds a configured usage price. The next window starts at the latest of
   the last `window_end`, the subscription's `created_at`, its `trial_ends_at`
   and the `created_at` of the usage item, so usage from before the item was added
   is never billed, and removing and re-adding the item does not bill the gap. It
   ends at the current full hour: requests are logged after the response, so the
   hour in progress is never reported. An empty window writes nothing.
3. The window is stored as a `usage_reports` row (`app/Models/UsageReport.php`),
   then sent. The row id is the event identifier, and the event timestamp is the
   window end minus one second. `attempted_at` is written before the call and
   never moved.

`app/Billing/ApiRequestMeter.php` counts logged API requests except 402, 429 and
5xx. A remote MCP call (`routes/ai.php`) goes through `LogApiRequest` like any
other, so it is billed too; the pricing and billing pages say so. Another meter
implements `app/Billing/UsageMeter.php` and gets a `meters` entry in
`config/billing.php`.

A member with `billing.manage` may read the organization's usage reports
(`app/Policies/UsageReportPolicy.php`); only `billing:report-usage` writes them,
never a person by hand.

**Rotating a usage price.** A subscriber's usage item keeps its old price until
Stripe moves it, and only prices in `config/billing.php` are reported. Changing
`STRIPE_PRICE_PRO_API_REQUESTS_MONTHLY` first would stop reporting for every
existing subscriber, so the command exits non-zero with "need attention" and logs
the subscription id of each item with no quantity that no configured price
explains. To rotate safely: move every subscription's item to the new price in
Stripe first, or keep the old price configured until none holds it, then change
the env value. A new item resets the start of the window to its own creation, so
usage between the two is not billed twice.

Known limits: usage in the last partial hour before a cancellation is not
billed, a purge bills no final usage, and `api:prune-logs` keeps 90 days, so an
outage longer than that loses usage. A definite rejection from Stripe (a wrong
key, no such meter) is abandoned after 23 hours like an unknown outcome. Before
turning metering on, set the invoice finalisation grace period to 72 hours in the
Stripe dashboard. Not checked against a real account: the v2 meter events
endpoint, the `duplicate_meter_event` answer (Stripe's reference lists it as a
400), Checkout with a licensed and a metered line, and usage during a trial
(`tests/Feature/Billing/UsageReportTest.php` fakes the gateway and the HTTP
client).

## Seats

A seat is an active membership of an active, non-deleted user, plus a pending
invitation. A suspended member is free.
`app/Billing/PlanSeatGuard.php` is the only place seats are counted; the guard
and the Stripe sync both ask it.

- **Limit.** `PlanSeatGuard::assertCanAdd()` reads `max_seats` from the
  organization's plan (`config/billing.php`) and refuses with
  `SeatLimitReached` (a `seats` validation error) when `used + adding` exceeds
  it. A plan with `max_seats` null has no limit. It counts under a row lock on
  the organization, inside the caller's transaction, so two invitations sent
  together cannot both take the last seat. It is bound over the unlimited
  default only while `billing.enabled` is true.
- **Seams.** Without billing the container binds `app/Contracts/UnlimitedSeatGuard.php`
  (never refuses) and `app/Contracts/NullSeatSync.php` (never calls Stripe), so
  the join chokepoint works the same with billing off. `SeatGuard::usage()`
  returns `app/Data/SeatUsageData.php` (used against limit) for the invite page;
  the unlimited guard returns null.
- **Invitations.** Accepting an invitation marks it accepted before the member is
  added, so it is not counted once as an invitation and again as a member.
  `billing.seat_counts.pending_invitations` turns the pending count off.
- **Sync.** `app/Billing/StripeSeatSync.php` runs from `RecountOrganizationSeats`.
  It sends the active-member count, never below `billing.seat_sync_minimum`, to
  `BillingGateway::updateQuantity()` only when it differs from
  `subscriptions.quantity`, and does nothing without a live subscription. A
  multi-item subscription has a null `quantity` (Cashier clears it), so the
  comparison reads the quantity of the plan's item through `PlanCatalog::lineFor`,
  and the adapter names that item's price in `updateQuantity`, because Cashier
  throws on a multi-item subscription without one.
  `billing.prorate` false switches proration off.
- **Reconcile.** `billing:sync-seats` runs daily over every subscribed
  organization, so a recount job that never ran heals within a day. One failing
  organization is reported and the rest still run.
- **Downgrades.** Members are never removed automatically; a plan below the
  current seat count only blocks new members and invitations.

## Revenue

`/admin/revenue` (`app/Http/Controllers/Admin/AdminRevenueController.php`) is a
platform-admin page, 404 while billing is off. `app/Actions/SummarizeRevenue.php`
reads the current figures from the subscriptions and the history from the last
365 rows of `app/Models/RevenueSnapshot.php`, a table that names no organization.
They reach the page as `app/Data/BillingRevenueData.php` and, per day or month,
`app/Data/BillingRevenuePointData.php`. MRR is the list price per seat
times the seats of each `default` subscription that is `active` or `past_due`
and has not ended; a yearly price is divided by 12 and rounded down, and a
subscription set to cancel counts until it ends. Trials, `unpaid`, `incomplete`,
tax, discounts, credit packs and metered usage are not counted
(`app/Billing/RevenueCalculator.php`).

- **Why the calculator reads `subscriptions`.** It is the one exception to
  "a plan comes from `CurrentPlan`": `CurrentPlan` answers for one organization
  and is cached, while revenue needs every row once. It still asks
  `PlanCatalog::lineFor`, which ignores status, so the calculator filters status
  itself and eager-loads `items`. A two-item subscription counts its plan item
  only; the metered item is not in the catalog.
- **Unpriced.** A paying subscription whose plan or amount is unknown
  (`Plan::amountMicros` returns null) keeps `subscriptions.snapshot_mrr_micros`,
  its last counted value, and shows in the unpriced count. It is never read as 0.
- **Snapshot.** `billing:snapshot-revenue` runs daily at 00:10
  (`app/Console/Commands/SnapshotRevenueCommand.php`, which does nothing while
  billing is off, runs `app/Actions/CaptureRevenueSnapshot.php`) in one transaction, under
  `RowSecurity::bypass` (without it row-level security returns no rows and MRR
  reads 0). It compares each subscription's current MRR with
  `snapshot_mrr_micros`: from 0 is new, more is expansion, less but above 0 is
  contraction. Churn is what remains, `previous MRR + new + expansion -
  contraction - current MRR`, so the identity holds to the micro even when a
  purge deleted a row. A second run on one day writes nothing, and the first
  snapshot is a baseline with no movement, and it is not written while a paying
  subscription is unpriced: the first capture with every payer priced is the
  baseline, so setting an amount later reports no phantom growth. A missed day
  rolls into the next snapshot, and a movement is filed under the day its
  snapshot was captured, never regrouped to the day it happened. A concurrent run
  that loses the unique `captured_on` race returns null. The walk loads only
  active, past due and trialing subscriptions, plus rows the last snapshot
  counted, so canceled history is never read.
- **No timestamp change.** The new value is written with `toBase()->update()`.
  `ResolveBillingStanding` starts the past-due grace clock at
  `subscriptions.updated_at`, so an Eloquent save would extend the grace period
  every day.
- **Why a table.** Price and quantity are overwritten in place and a purge
  deletes the row, so past MRR cannot be derived. A lapsed trial looks like a
  lost customer once Cashier clears `trial_ends_at`; `snapshot_mrr_micros` is 0
  for a trial, so it is not churn.
- **Churn, 30 days.** Churned subscriptions (or MRR) since the newest snapshot
  at least 30 days old, divided by that snapshot's paying subscriptions (or
  MRR). Without such a snapshot, or when it is more than 45 days old, the page
  says "Not enough history".
- **Changing `amounts`.** A change in `config/billing.php` shows up as
  expansion or contraction on the next snapshot. A subscription that was
  unpriced at its last snapshot (counted 0 after a baseline) and becomes priced
  is reported as new. No backfill is possible.
