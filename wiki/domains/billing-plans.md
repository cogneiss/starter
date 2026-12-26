---
title: Billing plans
status: current
supersedes: []
code_refs:
    - config/billing.php
    - app/Billing/Plan.php
    - app/Billing/PlanCatalog.php
    - app/Billing/CurrentPlan.php
    - app/Billing/PlanLine.php
    - app/Http/Controllers/PricingController.php
    - tests/Feature/Billing/PricingPageTest.php
    - tests/Unit/Billing/PlanLineTest.php
    - app/Billing/CreditPackCatalog.php
    - app/Actions/GrantPlanCredits.php
    - app/Actions/GrantTrialCredits.php
    - app/Billing/TrialEligibility.php
    - app/Billing/CashierBillingGateway.php
    - tests/Feature/Billing/TrialTest.php
    - app/Enums/KnownFeatures.php
    - tests/Feature/Billing/PlanFeatureResolutionTest.php
    - tests/Feature/Billing/PlanGateTest.php
    - app/Auth/Resolvers/DomainOrganizationResolver.php
    - app/Actions/UpdateOrganizationRole.php
    - app/Http/Controllers/Api/ResourceWriteController.php
    - app/Data/BillingPricingPlanData.php
    - resources/js/pages/pricing.tsx
    - app/Http/Controllers/Concerns/ResolvesBillableOrganization.php
updated: 2026-12-27
---

# Billing plans

The plan catalog is `config/billing.php`, not a table. `plans` is keyed by plan
key; each entry has `name`, `stripe_prices` (monthly and yearly ids from env),
`included_seats`, `max_seats` (null is unlimited), `features` and
`api_rate_tier`. `app/Billing/PlanCatalog.php` reads it (`all`, `find`,
`forPrice`, `default`) into `app/Billing/Plan.php` value objects.

Each plan also has `ai_credit_micros`, the AI credit a paid period grants by
interval; `app/Actions/GrantPlanCredits.php` grants it when a
`subscription_create` or `subscription_cycle` invoice is paid, or a
`subscription_update` invoice with a positive non-proration line (a plan or interval switch), with the invoice id as
the ledger reference. `credit_packs` lists one-off top-ups, read by
`app/Billing/CreditPackCatalog.php`; a pack without a Stripe price is hidden. Credit
never expires, and a pack does not lift the monthly AI budget cap.

## Trials

`trial_days` on a plan is a free trial taken through Checkout, with the card up
front. Null, blank and 0 mean none; 1, 2 and negative values are refused when
the catalog is read (`app/Billing/Plan.php`), because Checkout moves any trial
end to at least 48 hours ahead. `pro` reads `BILLING_PRO_TRIAL_DAYS`, blank by
default (`config/billing.php`).

`app/Billing/TrialEligibility.php` allows one trial per organization: billing
applies to it, the plan has trial days and it has no `subscriptions` row of any
status. So an organization that once paid without a trial never gets one. It is
asked when the Checkout session is created, so two sessions opened before either
completes both carry the trial. They do not carry a second credit grant (below).
`app/Billing/CashierBillingGateway.php` sets
`missing_payment_method` to `cancel`, never `pause`, which Cashier would count
as active. A trialing subscription is valid, so plan, features, seats and API
tier are the paid plan's, and the standing is good.

The first invoice of a trial has a subtotal of 0 and
`app/Actions/GrantPlanCredits.php` grants nothing for it; `amount_paid` is not
read, so a fully discounted invoice still grants. A plan priced at zero grants
nothing for the same reason. The rule covers `subscription_create` and
`subscription_cycle` only; a plan switch whose proration credit cancels the
charge still grants. `app/Actions/GrantTrialCredits.php` grants on a
`trialing` `customer.subscription.created`: `ai_credit_micros.trial` when set,
else the monthly amount times `trial_days` / 30, rounded down, for both
intervals. The subscription id is the ledger reference. A `canceled`
subscription never supplies the plan, even with a trial end in the future
(`app/Billing/CurrentPlan.php`). Not checked against
Stripe test mode: the zero subtotal and the billing reason of the first paid
invoice after a trial. `tests/Feature/Billing/TrialTest.php` covers the paths.

An organization gets one trial grant, ever
(`app/Actions/GrantTrialCredits.php`). The grant survives cancellation and
can be spent on the free plan. A user who creates several organizations and
starts a trial in each therefore collects the grant each time, and a card at
Checkout is the only friction. The knobs are `ai_credit_micros.trial` (set it
low) and keeping trials off (`BILLING_PRO_TRIAL_DAYS` blank, the default).

## The pricing page

`/pricing` (`app/Http/Controllers/PricingController.php`) is public and a 404
while `billing.enabled` is false; the nav link, the footer link and the sitemap
entry follow the same flag. It shows the default plan and each plan with at
least one Stripe price, in catalog order. The amount of each plan is `amounts`
in `config/billing.php`: the list price of one seat for one interval, in micros,
before tax and discounts. It is config because reading Stripe would put a
network call and a failure state behind a public page. Nothing compares it with
Stripe's price, so a price change is made in Stripe and in env together. An amount
that is not a whole non-negative number of micros (blank, `0.99`, `-5`) is unknown and reads "Price shown at checkout", never 0.
`included_seats` is not shown: Checkout charges every member, so next to a
per-member price it would read as free seats (`tests/Feature/Billing/PricingPageTest.php`).

Each plan reaches the browser as `app/Data/BillingPricingPlanData.php`: the
intervals that can be bought, the amounts, the seat cap, the trial days and the
enabled features, with no Stripe price id.

Known limit: a signed-in member without `billing.manage` still sees "Choose in
billing" when billing applies to their organization, and that page answers 403
(`resources/js/pages/pricing.tsx`,
`app/Http/Controllers/Concerns/ResolvesBillableOrganization.php`).

## Usage prices

A plan may carry a usage price per meter and interval in `metered_prices`, and
`meters` in `config/billing.php` names the Stripe event and the counting class. A
usage price never counts as a plan price: `Plan::hasPrice` does not match it, so
`PlanCatalog::forPrice` and `lineFor` skip a usage line whatever its position.
`PlanCatalog::meteredPrices` returns the prices a Checkout adds, and is empty
until both the event name and the price are set (`tests/Feature/Billing/MeteredCheckoutTest.php`).

## The free default plan

`default_plan` is `free`: every organization without a live subscription is on
it. It lists no features, so each feature falls through to `config/features.php`
and nothing changes for an installation that never turns billing on.

## Personal organizations are exempt

With `exempt_personal` true, a personal organization is always on the default
plan, even if a subscription row exists. Billing is also off entirely
(`enabled` is false) until `STRIPE_SECRET` is set, and then no lookup touches
the `subscriptions` table.

## How an organization's plan is found

`app/Billing/CurrentPlan.php` takes the newest subscription that is valid
(Cashier: active, trialing or in its cancellation grace period) or `past_due`,
and maps it to a plan through `PlanCatalog::lineFor`
(`app/Billing/PlanLine.php`: plan, interval, price, quantity). A single-price
subscription answers from its own `stripe_price` and `quantity`. Cashier nulls
both when a subscription has several items, so the line then comes from the
first item whose price is in the catalog. A `canceled` row is skipped, whatever
its trial end. An unknown single price maps to the default
plan and logs a warning with the price id only. The plan key is cached for 60
seconds under `$organization->cacheKey('plan')`; the webhook listener forgets it
by that name.

## What a downgrade keeps

A plan-gated feature ([[domains/feature-flags]]) blocks creating more, never
the data already there. After a downgrade to a plan without it:

- Custom roles stay, stay assigned and stay editable; a new one is refused.
- Verified host claims stay on file but the host stops resolving
  (`app/Auth/Resolvers/DomainOrganizationResolver.php`); email domains stay,
  nobody new can join or ask through them, and requests already pending can
  still be decided. A join mode can be turned off but not on.
- Existing avatars stay; uploading a new one is refused.
- The write API refuses every write with `plan_feature_unavailable`; reads are
  untouched.

Renaming a role also rewrites `organization_domains.join_role`, so a domain
keeps handing out the same role (`app/Actions/UpdateOrganizationRole.php`).

Features resolve override, then plan, then default
([[domains/feature-flags]]).
