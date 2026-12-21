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
    - app/Http/Controllers/OrganizationBillingController.php
    - app/Http/Controllers/OrganizationBillingCheckoutController.php
    - app/Http/Controllers/OrganizationBillingPortalController.php
    - app/Http/Controllers/Concerns/ResolvesBillableOrganization.php
    - app/Data/BillingSummaryData.php
    - app/Actions/StartBillingCheckout.php
    - app/Actions/OpenBillingPortal.php
    - app/Policies/OrganizationPolicy.php
    - resources/js/pages/organization-billing/show.tsx
    - app/Billing/PlanSeatGuard.php
    - app/Billing/StripeSeatSync.php
    - app/Console/Commands/SyncSeatsCommand.php
    - app/Contracts/UnlimitedSeatGuard.php
    - app/Contracts/NullSeatSync.php
    - app/Contracts/ReportsSeatUsage.php
    - app/Data/SeatUsageData.php
    - app/Data/BillingPlanData.php
    - app/Data/BillingStandingData.php
    - app/Policies/SubscriptionPolicy.php
    - app/Http/Requests/StartBillingCheckoutRequest.php
    - app/Billing/AGENTS.md
    - config/billing.php
updated: 2026-12-26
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
  start (key, name, seats, and which intervals have a price; the Stripe price ids
  never leave the server). `app/Data/BillingStandingData.php` is the shared
  `billing_standing` prop the read-only banner reads.
- **What it shows.** `app/Data/BillingSummaryData.php`: plan, Stripe status, seats in
  use against the plan's included and maximum seats, card brand and last four, the
  end date of a cancelled subscription, and the grace-period and past-due flags.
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
  the join chokepoint works the same with billing off. `PlanSeatGuard` also
  implements `app/Contracts/ReportsSeatUsage.php`, which returns
  `app/Data/SeatUsageData.php` (used against limit, null without a limit) for the
  invite page.
- **Invitations.** Accepting an invitation marks it accepted before the member is
  added, so it is not counted once as an invitation and again as a member.
  `billing.seat_counts.pending_invitations` turns the pending count off.
- **Sync.** `app/Billing/StripeSeatSync.php` runs from `RecountOrganizationSeats`.
  It sends the active-member count, never below `billing.seat_sync_minimum`, to
  `BillingGateway::updateQuantity()` only when it differs from
  `subscriptions.quantity`, and does nothing without a live subscription.
  `billing.prorate` false switches proration off.
- **Reconcile.** `billing:sync-seats` runs daily over every subscribed
  organization, so a recount job that never ran heals within a day. One failing
  organization is reported and the rest still run.
- **Downgrades.** Members are never removed automatically; a plan below the
  current seat count only blocks new members and invitations.

