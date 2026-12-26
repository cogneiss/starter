---
title: Interface
status: current
supersedes: []
code_refs:
    - resources/js/app.tsx
    - resources/js/components/cookie-consent.tsx
    - resources/js/components/value/money.tsx
    - resources/js/components/value/empty-value.tsx
    - resources/js/components/value/relative-time.tsx
    - components.json
    - vite.config.ts
    - config/inertia.php
    - app/Http/Middleware/HandleInertiaRequests.php
    - tests/Unit/Middleware/HandleInertiaRequestsTest.php
updated: 2026-12-26
---

# Interface

Inertia v3 and React 19, server-side routing, Tailwind v4. `resources/js/app.tsx`
is the only entry point. It renders in the browser and, through the
`@inertiajs/vite` plugin in `vite.config.ts`, on the server too: the plugin finds
the pages under `resources/js/pages` and wraps the same `createInertiaApp()` call
in the SSR bootstrap, so the provider tree cannot drift between the two. Browser
only setup (theme, error toasts, analytics) sits behind a `typeof window` check.
Server rendering is off by default. `config/inertia.php` reads
`INERTIA_SSR_ENABLED` (false in `.env.example`), and with it on,
`HandleInertiaRequests::handle()` still renders only requests with no signed-in
user, so a guest page gets server HTML and the app behind a sign-in never does
(`tests/Unit/Middleware/HandleInertiaRequestsTest.php` covers both). Turning it
on needs `bun run build:ssr`, which writes the server bundle to
`bootstrap/ssr/app.js`, and a running `php artisan inertia:start-ssr`.

## Layouts and components

- Two app shells (sidebar or header nav) and three auth layouts (simple, card,
  split) in `resources/js/layouts` — swap by changing one import.
- A shadcn-style component set on Base UI primitives (`base-nova`), so keyboard
  navigation, focus management and ARIA come from the primitive rather than from
  each component remembering.
- `components.json` is configured for the shadcn CLI (new-york style), so
  `bunx shadcn@latest add ...` drops components into
  `resources/js/components/ui`.
- Responsive down to mobile, collapsible sidebar with persisted state.
- Breadcrumbs, flash toasts (Sonner, flashed from the server with
  `Inertia::flash('toast', ...)`), loading spinners on submit, inline field
  errors, and a show/hide toggle on password fields with a real `aria-label`.
- Small hooks in `resources/js/hooks` for the fiddly parts: clipboard copy for
  recovery codes, initials for avatars, mobile breakpoint and navigation, current
  URL, appearance.

## Semantic value components

`resources/js/components/value` holds the thirteen values every app renders the
same way and formats differently on every page: `Money`, `Percent`, `DateValue`,
`RelativeTime`, `BooleanPill`, `StatusBadge`, `EmailValue`, `UrlValue`,
`PhoneValue`, `TagList`, `CodeValue`, `LongText`, and the `EmptyValue` the rest
fall back to.

Two properties are the reason they exist:

1. Hand any of them `null` and you get one em-dash with a screen-reader label.
   Never `NaN`, never `null`, never `Invalid Date`. That is what
   `empty-value.tsx` is for, and why the others delegate to it rather than each
   inventing a fallback.
2. Formatting goes through the platform's `Intl` APIs, so currency, number and
   date rendering follow the locale instead of a hand-rolled helper that is
   correct in one region.

`/_value-gallery` renders all of them with a value and without, outside
production. They now animate through the shared token module rather than through
per-component transitions, and that module answers with zero duration when the
operating system asks for reduced motion ([[domains/ux-motion-and-a11y]]).

## What the root provides

`resources/js/app.tsx` wraps every page in two things beyond the tooltip
provider. `ConfirmProvider` makes destructive confirmation a call rather than a
component each page mounts, and `installHttpErrorHandlers()` gives every failed
request a sentence a person can act on instead of a silent no-op
([[domains/ux-primitives]]). Both are installed once at the root precisely
because the per-page version is the one a new page forgets.

The root reads the CSP nonce from the layout's `csp-nonce` meta tag and hands it
to Inertia, so the progress bar's injected style passes the policy
([[operations/ops-csp]]).

The root also hooks Inertia's `navigate` event to track pageviews and identify
the signed-in user, through `resources/js/lib/analytics.ts`. No provider ships
by default, so this is a no-op until one is wired in, and Do Not Track silences
it regardless ([[operations/ops-analytics]]).

The kit's larger surfaces are built from the same components: the ⌘K palette
([[domains/ux-search-and-palette]]), the data table with its filters, views,
column controls and detail drawer ([[domains/ux-list-kit]],
[[domains/ux-filters-and-saved-searches]]), the notification bell and panel
([[domains/ux-realtime-notifications]]), and the activation checklist
([[domains/ux-onboarding]]).

## Build

Vite+ (Rolldown) via `vite.config.ts`, with the React Compiler enabled through
Babel, so manual `useMemo` and `useCallback` are not needed. Preload `Link`
headers are added to responses, and the `appearance` and `sidebar_state` cookies
are left unencrypted so the server can read them before hydration
([[features/account-settings]]). The `cookie_consent` cookie is too, and
`resources/js/components/cookie-consent.tsx` shows the banner it answers while
analytics is configured ([[operations/ops-analytics]]).

Accessibility is gated, not assumed: every page ships through axe-core at level 3
([[operations/testing]]).

## Added since

`HandleInertiaRequests` now shares `helpTopic` for the contextual help drawer
([[domains/ux-help-drawer]]) and hides `aiAssist` while the platform AI kill
switch is on ([[domains/ai-kill-switch-and-reservations]]). The Inertia progress bar
colour in `resources/js/app.tsx` reads the brand token `var(--primary)` instead of a
hex literal ([[domains/ux-convention-tests]]).
