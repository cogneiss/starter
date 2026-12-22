---
title: Billing plans
status: current
supersedes: []
code_refs:
    - config/billing.php
    - app/Billing/Plan.php
    - app/Billing/PlanCatalog.php
    - app/Billing/CurrentPlan.php
    - app/Billing/CreditPackCatalog.php
    - app/Actions/GrantPlanCredits.php
    - app/Enums/KnownFeatures.php
    - tests/Feature/Billing/PlanFeatureResolutionTest.php
    - tests/Feature/Billing/PlanGateTest.php
    - app/Auth/Resolvers/DomainOrganizationResolver.php
    - app/Actions/UpdateOrganizationRole.php
    - app/Http/Controllers/Api/ResourceWriteController.php
updated: 2026-12-23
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
