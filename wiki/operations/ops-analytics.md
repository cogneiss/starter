---
title: The analytics seam
status: current
supersedes: []
code_refs:
    - app/Support/Analytics/DispatchesAnalytics.php
    - app/Support/Analytics/PostHogReporter.php
    - app/Support/Analytics/NullAnalyticsReporter.php
    - app/Support/Analytics/Attributes/Track.php
    - app/Support/Analytics/Attributes/NoTrack.php
    - app/Http/Middleware/HonorDoNotTrack.php
    - config/services.php
    - tests/Feature/AnalyticsTest.php
    - app/Contracts/AnalyticsReporter.php
    - app/Jobs/SendAnalyticsEvent.php
    - app/Listeners/RecordAnalyticsEvent.php
    - app/Support/Analytics/CookieConsent.php
    - app/Http/Middleware/HonorDoNotTrack.php
    - app/Http/Controllers/SessionController.php
    - resources/js/lib/analytics.ts
    - resources/js/components/cookie-consent.tsx
    - tests/Feature/CookieConsentTest.php
    - app/Data/CookieConsentData.php
    - app/Enums/CookieConsentChoice.php
updated: 2026-12-26
---

# The analytics seam

Product analytics without a hard dependency. With `POSTHOG_KEY` set,
`PostHogReporter` sends events to PostHog (`POSTHOG_HOST` for self-hosted);
blank, `NullAnalyticsReporter` swallows them. Same zero-key contract as
[[operations/ops-error-reporting]]: keyless boot, no stray network calls
from the suite.

## What gets tracked

Tracking is automatic for organization-scoped models and opt-in beyond the
default. `RecordAnalyticsEvent` (`app/Listeners/RecordAnalyticsEvent.php`) is a
wildcard Eloquent listener registered in `AppServiceProvider`. For any model
using `BelongsToOrganization` it tracks `created` and `deleted` with no
per-model wiring. `#[Track(['updated'])]` on a model adds more events and
`#[NoTrack]` on a model opts it out entirely. Both attributes target classes, not
actions. An event is named `<snake_model>.<action>` and carries the model name,
key and organization id; an `updated` event adds the changed attribute names,
never a value (`AnalyticsReporter`'s docblock states the same rule:
identifiers only, never an attribute value).

Three models opt out with `#[NoTrack]`: `Activity`, `ApiIdempotencyKey` and
`ApiRequestLog`, because telemetry and the API's own bookkeeping rows must
never generate telemetry. `tests/Feature/AnalyticsTest.php` ("opts out exactly
the declared models") fails when a model gains or loses the attribute without
that list changing, so a new opted-out model is named in the test and here.

`App\Contracts\AnalyticsReporter` is the provider contract: `identify`, `group`,
`track` and `reset`. `PostHogReporter` turns each call into a queued
`SendAnalyticsEvent`, the one HTTP POST to `{host}/capture/`, so a slow or down
provider never blocks a response.

## Do Not Track

Server side, `DispatchesAnalytics` (used by the reporters) checks the request's
`DNT` header and sends nothing when it is `1`, whatever driver is bound.
Global Privacy Control is not read by either file. `HonorDoNotTrack`
only shares the same `DNT: 1` signal with the front end as the Inertia prop
`doNotTrack`; its docblock says the application ships the signal, not front-end
analytics.

## Consent

With `POSTHOG_KEY` set and no `DNT: 1`, the shared prop `cookieConsent`
(`app/Data/CookieConsentData.php`) has `required`
true and a banner asks for an answer, stored in the first-party
`cookie_consent` cookie (`app/Enums/CookieConsentChoice.php`: `granted` or `denied`, 180 days, left unencrypted so the
browser can write it). `DispatchesAnalytics::suppressed()` then sends nothing for
a request that has a session unless the cookie is `granted`; a missing or unknown
value counts as denied (`app/Support/Analytics/CookieConsent.php`). `HonorDoNotTrack`
records the answer in Laravel Context, which travels with every job the request
queues, so a denied visitor's import job sends nothing either. A call with no
session and no such answer (an API token, the console, the scheduler) is still
sent: those events carry a model name and ids only. Logging out expires the cookie
(`SessionController::destroy`), because events carry the signed-in person's id and
the next person on that browser has not been asked. The same person is asked
again at their next visit. The browser gate in `resources/js/lib/analytics.ts`
is closed until `setAnalyticsConsent(true)` and resets the provider on withdrawal.
The Stripe webhook runs in the `web` group, so its events are suppressed; that is
recorded as a known limit in `DispatchesAnalytics`. The Do Not Track section above
is unchanged: DNT still wins over a granted cookie.

Deleting an account ([[operations/ops-gdpr]]) leaves nothing to scrub here
precisely because identifiers were anonymised on the way out.
