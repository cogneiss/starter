---
title: Billing plans
status: current
supersedes: []
code_refs:
    - config/billing.php
    - app/Billing/Plan.php
    - app/Billing/PlanCatalog.php
    - app/Billing/CurrentPlan.php
    - app/Enums/KnownFeatures.php
    - tests/Feature/Billing/PlanFeatureResolutionTest.php
updated: 2026-12-21
---

# Billing plans

The plan catalog is `config/billing.php`, not a table. `plans` is keyed by plan
key; each entry has `name`, `stripe_prices` (monthly and yearly ids from env),
`included_seats`, `max_seats` (null is unlimited), `features` and
`api_rate_tier`. `app/Billing/PlanCatalog.php` reads it (`all`, `find`,
`forPrice`, `default`) into `app/Billing/Plan.php` value objects.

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
and maps its `stripe_price` to a plan. An unknown price maps to the default
plan and logs a warning with the price id only. The plan key is cached for 60
seconds under `$organization->cacheKey('plan')`; the webhook listener forgets it
by that name.

Features resolve override, then plan, then default
([[domains/feature-flags]]).
