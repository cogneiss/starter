---
title: Feature flags
status: current
supersedes: []
code_refs:
    - app/Enums/KnownFeatures.php
    - app/Http/Controllers/OrganizationRoleController.php
    - app/Http/Controllers/OrganizationDomainController.php
    - app/Http/Controllers/JoinableOrganizationController.php
    - app/Http/Controllers/Api/ResourceWriteController.php
    - app/Http/Controllers/MemberAvatarController.php
    - app/Auth/Resolvers/DomainOrganizationResolver.php
    - resources/js/components/plan-upgrade-notice.tsx
    - tests/Feature/Billing/PlanGateTest.php
    - app/Billing/CurrentPlan.php
    - app/Models/FeatureOverride.php
    - app/Console/Commands/ExpireFeatureOverridesCommand.php
    - config/features.php
    - config/pennant.php
    - tests/Feature/FeatureFlagTest.php
    - app/Ai/Agents/DashboardBriefing.php
updated: 2026-12-21
---

# Feature flags

Pennant, configured in `config/pennant.php`, with one addition: every flag is
declared in `app/Enums/KnownFeatures.php` before it is used.

`config/pennant.php` makes the `array` store the default (`PENNANT_STORE`
overrides it), because every flag is resolved from the `feature_overrides` table
on each request and nothing should go stale. `config/pennant.php` holds only that
one key. The `stores` list comes from Pennant's own config, which defines the
`array` store and a `database` store on the `features` table and defaults to
`database` when `PENNANT_STORE` is unset (`vendor/laravel/pennant/config/pennant.php`).

## Why a registry in front of Pennant

A flag checked by string has one failure mode, and it is the bad one: a typo
resolves to "off". The feature is simply absent, in production, silently, and the
string looks correct in review. With the enum, a typo does not compile, and
`tests/Feature/FeatureFlagTest.php` covers the registry itself.

## Defaults

`config/features.php` sets the defaults:

| Flag                    | Env                             | Default |
| ----------------------- | ------------------------------- | ------- |
| `ai-assist-enabled`     | `FEATURE_AI_ASSIST_ENABLED`     | `false` |
| `ai-briefing-enabled`   | `FEATURE_AI_BRIEFING_ENABLED`   | `false` |
| `impersonation-enabled` | `FEATURE_IMPERSONATION_ENABLED` | `false` |
| `social-login-enabled`  | `FEATURE_SOCIAL_LOGIN_ENABLED`  | `false` |

## Plan-gated features

Five more cases decide what a plan includes, and each defaults to `true` in
`config/features.php`, so an installation without billing is all-on:

| Flag             | Gated entry point                                                                                              |
| ---------------- | -------------------------------------------------------------------------------------------------------------- |
| `custom-roles`   | creating a role (`app/Http/Controllers/OrganizationRoleController.php`)                                         |
| `custom-domains` | adding a host claim and answering on one (`app/Http/Controllers/OrganizationDomainController.php`, `app/Auth/Resolvers/DomainOrganizationResolver.php`) |
| `domain-join`    | adding an email domain, switching a join mode on, joining or asking (`app/Http/Controllers/JoinableOrganizationController.php`) |
| `write-api`      | every write on `/api/v1` (`app/Http/Controllers/Api/ResourceWriteController.php`)                               |
| `media-library`  | uploading a member avatar (`app/Http/Controllers/MemberAvatarController.php`)                                   |

A page answers 404; the write API answers 403 with the error code
`plan_feature_unavailable`. A live override still wins over the plan, so
support can grant a feature to one organization. `plan-upgrade-notice`
(`resources/js/components/plan-upgrade-notice.tsx`) tells the person why a
screen is read-only. What a downgrade keeps is in [[domains/billing-plans]].

All four of the first set ship off. Impersonation is a support tool that reads another user's
data, and social login needs credentials that do not exist in a fresh clone —
neither should be on because nobody chose.

The AI briefing and the draft-with-AI field assist are off for a third reason: they spend money. `DraftFieldText` checks `KnownFeatures::AiAssistEnabled->enabledFor($organization)` and answers 404 when it is off, and `HandleInertiaRequests` shares the same answer as `aiAssist` so the button never renders.

The briefing, specifically: `DashboardBriefing`
checks `KnownFeatures::AiBriefingEnabled->enabledFor($organization)` and returns
nothing when it is off, so the dashboard renders without it rather than failing.
A flag on the per-organization override is how one organization tries the
briefing while the rest of the tenancy does not pay for it
([[domains/ai-metering-and-quotas]]).

## Resolution order

`KnownFeatures::enabledFor` (`app/Enums/KnownFeatures.php`) checks a live
override first, then the organization's plan, then the `config/features.php`
default. The plan comes from `app/Billing/CurrentPlan.php`; a feature the plan
does not list falls through to the default, so the free plan changes nothing.
`KnownFeatures::rateTierFor` does the same for the `api-rate-tier` string:
the plan's `api_rate_tier`, else `rate_tiers.default`. See [[domains/billing-plans]].

## Per-organization overrides

`app/Models/FeatureOverride.php` stores an override for one organization, with an
optional expiry. Expired rows are dropped by:

```bash
php artisan app:expire-feature-overrides
```

`FeatureOverride` has no resource adapter and is exempted in
`config/conventions.php` as _pending resource adapter_ — a temporary reason, and
it says so ([[architecture/convention-guards]]).

Not every registry entry is a boolean case. `KnownFeatures::API_RATE_TIER` is a
class constant instead, because that Pennant feature resolves to a string — an
organization's API rate tier — rather than a true/false switch; naming it
through the registry still keeps a typo from existing. Its default lives in
`config/api.php`, not `config/features.php`
([[operations/ops-usage-and-limits]]).

The two flagged features are described in [[features/organizations]]
(impersonation) and [[features/authentication]] (social login).
