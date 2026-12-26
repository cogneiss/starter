---
type: plan
status: draft
tags: [auth, legal, consent, admin, social-login, security]
relatedTo: [todo/b2b-additions-access.status.json, FEATURES.md, wiki/features/authentication.md, wiki/domains/auth-drivers.md, wiki/operations/ops-csp.md, wiki/operations/ops-analytics.md, wiki/operations/ops-admin-area.md]
---

# Plan: access additions (legal pages, cookie consent, disable a user, Microsoft sign-in)

Written against `feat/b2b-additions` at `630a794` on 2026-12-26. Nothing here is built.
The schema in F1 needs an owner yes before the first migration (`.ai/rules/database.md`).
Facts carry a file or a URL. "Not checked" means exactly that.

## 1. Summary

| Id | Goal | Schema | New package | Worker |
| --- | --- | --- | --- | --- |
| F1 | Terms and privacy pages; acceptance recorded for every new account | one table | none | W1 |
| F2 | Cookie consent that gates analytics | none | none | W1, after F1 |
| F3 | Platform admin disables and re-enables a user | none | none | W2 |
| F4 | Microsoft (Entra ID) sign-in | none | `socialiteproviders/microsoft:^5.0` | W3 |

### Start gate

1. The tree held uncommitted dependency upgrades when this was written (`composer.json`, `composer.lock`,
   `package.json`, `bun.lock`, and `AGENTS.md` without its Herd section). This plan did not make them. The
   owner commits or drops them before any worktree is cut, because F4 edits the two composer files.
2. This file and the status file below are committed, or no worktree contains them.
3. The owner has answered section 4. F1 does not start without D0.

### Rules for every worker

- Read `AGENTS.md`, `.ai/rules/index.md` and each rule file it maps to your paths. Load the
  `testing-best-practices` skill before writing tests.
- **No new `##` or `###` heading in `FEATURES.md` and no new file under `wiki/`.**
  `tests/Feature/SitemapTest.php` hard-codes 25 feature pages and 101 docs pages, so parallel
  branches that each add one collide. Extend existing sections and pages.
- `tests/Feature/FeaturesCoverageTest.php` fails for a route name, Action class or config file that
  `FEATURES.md` does not name. Name yours in the section given per feature.
- After changing `app/Data` or an enum with `#[TypeScript]`: `composer typescript:generate`, commit
  `resources/js/types/generated.d.ts`. After changing routes, regenerate Wayfinder as the build does.
- A string key exists in both `lang/en/ui.php` and `lang/nl/ui.php`
  (`tests/Unit/LocaleKeyParityTest.php`).
- `config/install.php` holds exact-match edits for `routes/web.php`, `bootstrap/app.php`,
  `AppServiceProvider.php`, `HandleInertiaRequests.php`, `app-shell.tsx`, `admin/index.tsx` and
  `lang/*/ui.php`. Add lines beside existing ones; do not reword or reflow existing lines.
- The done-checks run without coverage, but `composer test:unit` demands exactly 100%. Every branch that
  throws or returns early needs a test.
- Before finishing: `vendor/bin/pint --dirty --format agent`, `composer test:types`, your done-check.
- After a wiki edit, set `updated:` and add new proving files to `code_refs`.

### Status file (the orchestrator creates it before the worktrees are cut)

`todo/b2b-additions-access.status.json`. No worker creates it, or four branches conflict on it.
A worker changes only its own phase, by running
`bin/recheck-status --only=<id> todo/b2b-additions-access.status.json`, and commits that with the
code (`.githooks/commit-msg` requires a staged status file on a `feat`).

```json
{
    "created": "2026-12-26",
    "plan": "todo/specs/b2b-additions-access.md",
    "order_note": "F1 then F2 in one worktree. F3 and F4 in parallel. Merge order F4, F3, F1, F2.",
    "phases": [
        {
            "id": "F1",
            "name": "terms and privacy pages, acceptance recorded for every new account",
            "status": "failing",
            "command": "vendor/bin/pest tests/Feature/LegalPagesTest.php tests/Feature/LegalAcceptanceTest.php tests/Feature/SignupModeTest.php tests/Feature/Controllers/UserControllerTest.php tests/Feature/Controllers/SocialAuthControllerTest.php tests/Feature/GdprExportTest.php tests/Feature/GdprDeleteTest.php tests/Feature/SitemapTest.php tests/Unit/Conventions/SchemaConventionTest.php tests/Unit/LocaleKeyParityTest.php tests/Feature/FeaturesCoverageTest.php tests/Feature/FeaturesPathsTest.php --compact --no-coverage && php artisan wiki:lint"
        },
        {
            "id": "F2",
            "name": "cookie consent gates analytics on the server and in the browser",
            "status": "failing",
            "command": "vendor/bin/pest tests/Feature/CookieConsentTest.php tests/Feature/AnalyticsTest.php tests/Feature/AnalyticsPageTest.php tests/Feature/CspTest.php tests/Feature/ZeroKeyBootTest.php tests/Browser/CookieConsentTest.php tests/Unit/LocaleKeyParityTest.php tests/Unit/Conventions/UxTokenConventionTest.php tests/Feature/FeaturesCoverageTest.php tests/Feature/FeaturesPathsTest.php --compact --no-coverage && bun run test:js && php artisan wiki:lint"
        },
        {
            "id": "F3",
            "name": "platform admin disables and re-enables a user",
            "status": "failing",
            "command": "vendor/bin/pest tests/Feature/Controllers/AdminUserStatusTest.php tests/Feature/Controllers/AdminAccessTest.php tests/Feature/Controllers/AdminPagesTest.php tests/Feature/Middleware/EnsureUserIsActiveTest.php tests/Feature/SeatRecountDispatchTest.php tests/Feature/OrganizationLeaveTest.php tests/Feature/OrganizationOwnershipTransferTest.php tests/Unit/Actions/OrganizationMembershipLifecycleTest.php tests/Feature/Controllers/OrganizationMemberControllerTest.php tests/Feature/Controllers/BulkActionTest.php tests/Feature/GdprDeleteTest.php tests/Feature/ApiTokenScopeTest.php tests/Feature/AuditChainTest.php tests/Feature/PrecognitionParityTest.php tests/Unit/LocaleKeyParityTest.php tests/Feature/FeaturesCoverageTest.php tests/Feature/FeaturesPathsTest.php --compact --no-coverage && php artisan wiki:lint"
        },
        {
            "id": "F4",
            "name": "Microsoft sign-in that trusts only a domain-verified email claim",
            "status": "failing",
            "command": "vendor/bin/pest tests/Unit/Support/MicrosoftProviderTest.php tests/Unit/Actions/LinkSocialAccountTest.php tests/Unit/Actions/EnabledSocialProvidersTest.php tests/Feature/Controllers/SocialAuthControllerTest.php tests/Feature/Console/DoctorTest.php tests/Feature/ZeroKeyBootTest.php tests/Feature/FeaturesCoverageTest.php tests/Feature/FeaturesPathsTest.php tests/Feature/Docs/NotIncludedParityTest.php --compact --no-coverage && composer test:deps && php artisan wiki:lint"
        }
    ]
}
```

## 2. Package evidence

Queried 2026-12-26 from `repo.packagist.org/p2/<name>.json` and `registry.npmjs.org/<name>`. None is
flagged abandoned or deprecated in its registry metadata.

| Package | Latest | Released | Constraints | Verdict |
| --- | --- | --- | --- | --- |
| `socialiteproviders/microsoft` | 5.0.0 | 2026-12-19 | php ^8.1, firebase/php-jwt ^7.0, socialiteproviders/manager ^4.4 | **Use.** Verifies the ID token (signature, issuer, audience, expiry) and exposes its claims |
| `socialiteproviders/manager` (pulled in) | 4.10.0 | 2026-08-16 | php ^8.3, illuminate/support ^12 or ^13, socialite ^5.29 | Compatible: the lock has socialite v5.33.0 and php-jwt v7.3.1 |
| `socialiteproviders/microsoft-azure` | 5.3.0 | 2026-12-13 | php ^8.0, manager ^4.4 | Reject. Its `Provider` class is marked `@deprecated` in favour of the package above, and it reads no ID token |
| `laravel/socialite` | 5.33.0 | 2026-11-11 | illuminate ^12 or ^13 | Ships no Microsoft driver (`vendor/laravel/socialite/src/Two` listed) |
| `vanilla-cookieconsent` | 3.3.1 | 2026-12-05 | no dependencies | Maintained, not chosen (F2) |
| `react-cookie-consent` | 10.0.2 | 2026-08-02 | react >=18, js-cookie | Reject: inline style defaults with literal colours (`#353535`, `#ffd42d`) |
| `spatie/laravel-cookie-consent` | 3.5.0 | 2026-06-15 | illuminate ^11 to ^13 | Reject: Blade view with an inline `<script>` that has no nonce, and only an "agree" button |
| `whitecube/laravel-cookie-consent` | v1.3.10 | 2026-05-25 | laravel ^9 to ^13 | Not chosen. Source not checked |
| `cybercog/laravel-ban` | 4.11.0 | 2026-03-01 | illuminate ^9 to ^13 | Reject: the kit already has `users.is_active` and its middleware; a second flag would disagree with it |
| `mchev/banhammer` | v2.5.0 | 2026-03-30 | illuminate ^9 to ^13 | Reject, same reason |

Legal acceptance, from four Packagist searches ("laravel terms acceptance", "laravel legal consent",
"laravel policy acceptance", "terms of service laravel"):

| Package | Latest | Released | Constraints | Verdict |
| --- | --- | --- | --- | --- |
| `pushery/legal-consent-for-laravel` | v0.69.0 | 2026-12-24 | php ^8.4, laravel ^13 | The strongest: append-only ledger, Markdown sources, re-consent gate. Not chosen: still 0.x with 90 releases since 2026-07-11, its interface is Blade or Livewire, and it does far more than D1 asks for. Take it instead if the owner wants a re-consent gate |
| `maize-tech/laravel-legal-consent` | 3.3.0 | 2026-07-01 | illuminate ^11 to ^13 | Not chosen: about 2,000 downloads. Source not checked |
| `vlados/laravel-legal-documents` | v2.0.0 | 2026-09-21 | illuminate ^11 to ^13 | Not chosen: about 2,500 downloads. Source not checked |
| `asdrubalp9/laravel-legal-consent` | v0.3.0 | 2026-10-09 | illuminate ^11 or ^12 | Reject: no Laravel 13 |

In-house is one table and two actions on top of the kit's Markdown pipeline.

Not checked: `composer require --dry-run` (the sandbox blocks the local PHP wrapper). The php ^8.3 and
^8.1 constraints admit 8.5. F4 runs the dry-run first and stops if it changes any other package.

---

## F1. Terms and privacy pages with acceptance at signup

### Package decision

None; see section 2.

### Goal

`/legal/terms` and `/legal/privacy` render Markdown from the repository. Every account `CreateUser`
makes gets one row per document saying who accepted which version and when.

### Deepen

1. *What a professional adds:* the version is recorded by the server from the file, never taken from the
   form; the record is written in the same transaction as the account.
2. *Rawest material:* `app/Actions/CreateUser.php`, which every signup path runs through; the 16
   `post(route('register.store'` calls in `tests`.
3. *Instruments:* Pest per signup path; `SchemaConventionTest`; `GdprExportTest`, which enumerates
   `information_schema` for `user_id`.
4. *Outside check:* a count of accounts without acceptance rows is 0 after each path.

### Decisions

- **Versioning.** Each file has `version: "2026-12-26"` in its front matter. Bump it when the meaning
  changes, not for a typo. Git history holds the text of each version.
- **Existing users are not re-prompted** (default, D1). A new version binds new signups. Announce a
  material change with an admin announcement or an email. People who registered before this feature
  have no row, and none is invented for them.
- **Password form:** a required, unticked checkbox. **First social sign-in:** there is no form, so a
  notice under the provider buttons says that continuing accepts both documents, and `CreateUser`
  records it (D2).
- **Wording.** The person *agrees to* the terms and *has read* the privacy notice. Those are different acts,
  so the label says both and each document has its own row.
- **Files are required.** A missing or malformed file throws, so signup cannot run without a record.

### Schema (needs a yes)

```text
legal_acceptances        owned by a person, not an organization
  id            uuid         primary key
  user_id       uuid         not null, references users, cascade on delete
  document      string       not null, cast to LegalDocument (terms, privacy)
  version       string(32)   not null, the front matter version at that moment
  accepted_at   timestamp    not null, UTC
  unique  (user_id, document, version)     also the index that leads with user_id
```

- Read by `user_id` (personal-data export, support questions).
- No `organization_id`, so no organization scope and no `RowSecurity::protectTable`.
- `DeleteAccount` keeps the rows: they hold no name, email, IP or user agent. `gdpr:purge` hard-deletes
  the user and the cascade removes them.
- No `created_at` or `updated_at`: a row is never edited. No IP or user agent is stored, on purpose.

### Create

| Path | Content |
| --- | --- |
| `content/legal/terms.md`, `content/legal/privacy.md` | `title`, `description`, quoted `version`; placeholder text that says it is a template and not legal advice |
| `app/Enums/LegalDocument.php` | `Terms = 'terms'`, `Privacy = 'privacy'` |
| `app/Support/Legal/LegalPage.php` | readonly value object, shaped like `app/Support/Blog/BlogPost.php`: document, title, description, version, body |
| `app/Actions/LoadLegalPage.php` | `handle(LegalDocument $document): LegalPage`. Reads `config('site.legal_path')`, uses `ParseFrontMatter`, throws `LogicException` when the file, title or version is missing |
| `app/Actions/RecordLegalAcceptance.php` | `handle(User $user): void`. One row for each `LegalDocument` case with the version `LoadLegalPage` returns |
| `app/Models/LegalAcceptance.php`, `database/factories/LegalAcceptanceFactory.php` | `HasUuids`, `#[WithoutTimestamps]`, casts; copy the shape of `app/Models/SocialAccount.php` |
| `database/migrations/<ts>_create_legal_acceptances_table.php` | the table above, with `down()` |
| `app/Data/LegalPageData.php` | `#[TypeScript]`: title, description, version, html |
| `app/Http/Controllers/LegalPageController.php` | `show(LegalDocument $document, ...)`; renders `legal/show` through `RenderMarkdown` |
| `resources/js/pages/legal/show.tsx` | `PublicShell` + `Seo` + the prose block from `resources/js/pages/blog/show.tsx`; shows the version |
| `resources/js/components/legal-notice.tsx` | the social notice with links to both pages |
| `tests/Feature/LegalPagesTest.php`, `tests/Feature/LegalAcceptanceTest.php` | below |

### Edit

| Path | Change |
| --- | --- |
| `routes/web.php` (shared) | after the blog routes: `Route::get('legal/{document}', [LegalPageController::class, 'show'])->name('legal.show')`. The enum binding gives a 404 for any other value |
| `config/site.php` | `'legal_path' => base_path('content/legal')` |
| `app/Actions/CreateUser.php` (shared) | inject `RecordLegalAcceptance`; call it right after `User::query()->create()`, inside the transaction |
| `app/Http/Requests/CreateUserRequest.php` | `'terms' => ['accepted']` |
| `app/Http/Controllers/UserController.php` | `safe()->except(['password', 'terms'])` |
| `resources/js/pages/user/create.tsx` | checkbox above the submit button: `<Checkbox id="terms" name="terms" />`, a label with both links, `InputError` for `errors.terms` |
| `resources/js/pages/session/create.tsx` (shared with F4) | `<LegalNotice />` directly after the provider buttons, inside the `socialProviders.length > 0` block |
| `resources/js/components/public-shell.tsx` | two footer links |
| `app/Http/Controllers/SitemapController.php` | append both pages at the end; `SitemapTest` reads `$xml->url[1]` by position |
| `config/gdpr.php` | add `legal_acceptances` to `tables` |
| `lang/en/ui.php`, `lang/nl/ui.php` (shared) | a `legal` group: `terms`, `privacy`, `version`, `accept`, `social_notice` |
| `lang/en/validation.php`, `lang/nl/validation.php` | a readable message for `terms.accepted`, if the default reads badly |
| `FEATURES.md` (shared) | Authentication: acceptance, `RecordLegalAcceptance`. Pages: `legal.show`, `LoadLegalPage` |
| `wiki/features/pages.md`, `wiki/features/authentication.md`, `wiki/operations/ops-gdpr.md` | short paragraphs, `code_refs` |
| Tests that post to `register.store` | send `'terms' => true`: `AddOrganizationMemberTest`, `FormFrictionTest`, `SignupModeTest`, `BreachedPasswordTest`, `UserControllerTest`, `DomainJoinSignupModeTest` |

### Tests

- Both pages render, show their version and escape raw HTML. `/legal/other` is a 404.
- A file without a version throws. The two shipped files parse.
- Password signup without `terms`: validation error, no user. With it: two rows with the file versions.
- Two rows exist after: a first social sign-in, an invitation signup, a waitlist-approved signup.
- A second social sign-in by the same person adds no row.
- A `version` sent in the request changes nothing.
- When `RecordLegalAcceptance` throws, no user exists.
- The personal-data export contains the rows.

### Traps

- Models are unguarded. If `terms` stays in the attributes, `User::create` writes to a column that does
  not exist and signup is a 500.
- `ParseFrontMatter` parses with `Yaml::PARSE_DATETIME`: an unquoted `2026-12-26` becomes a `DateTime`.
  Quote it in the files. The loader accepts a string only and names the file in its exception.
- `LoadDocPages` reads `wiki/`. Copy the shape of `LoadBlogPosts`, not of `LoadDocPages`.
- `tests/Unit/Conventions/MassAssignmentBoundaryTest.php` bans `$request->except(`. `safe()->except(` is fine.
- A social visitor on the register page sees no provider buttons, so the notice belongs on the login page.

### Contract criteria

| id | criterion | check |
| --- | --- | --- |
| F1-1 | Each of the four signup paths leaves exactly one row per document | `vendor/bin/pest tests/Feature/LegalAcceptanceTest.php --compact --no-coverage` |
| F1-2 | Password signup without acceptance creates no user | same file |
| F1-3 | The stored version equals the file's version whatever the request sends | same file |
| F1-4 | Both pages are public, in the sitemap and linked in the footer | `vendor/bin/pest tests/Feature/LegalPagesTest.php tests/Feature/SitemapTest.php --compact --no-coverage` |
| F1-5 | The migration runs up, down and up on three engines | `bin/check-migrations --strict` |
| F1-6 | The new table is declared for export | `vendor/bin/pest tests/Feature/GdprExportTest.php --compact --no-coverage` |

---

## F2. Cookie consent

### Goal

With analytics configured, nothing about a browser visit is sent until the person says yes, and the
answer can be changed at any time. With no analytics key there is no banner.

### Deepen

1. *What a professional adds:* refusing is as easy as accepting; withdrawing is one click away; the gate
   is on the sender, not only in the interface.
2. *Rawest material:* the only live sender is the server: `PostHogReporter` through
   `DispatchesAnalytics`. `resources/js/app.tsx` calls `configureAnalytics(null, ...)`, so the browser
   sends nothing today.
3. *Instruments:* `Queue::fake()` counting `SendAnalyticsEvent`; a browser test under the enforced CSP.
4. *Outside check:* zero queued events before consent, one after, zero after withdrawal.

### Package decision

In-house component on the existing `Button`. `vanilla-cookieconsent` is maintained and has no
dependencies, but it costs 10.7 KB of JS and 5.5 KB of CSS gzipped (measured from the 3.3.1 tarball),
builds its own DOM (23 `innerHTML` uses), carries 28 distinct colour literals to override and wants its
own copy of the strings. What it is good at, blocking third-party scripts by category, has nothing to act
on: the kit loads none. Switch to it when a second category of browser script appears. Its behaviour
under this CSP: not checked.

### Schema

No schema change. The answer lives in a first-party cookie.

### Design

- Cookie `cookie_consent`, value `granted` or `denied`, `path=/`, `SameSite=Lax`, `Secure` on https,
  max-age 180 days. Written by the browser, read by both sides, so it is left unencrypted beside
  `appearance` and `sidebar_state`.
- **Server gate**, in `DispatchesAnalytics::suppressed()`, in this order:
  1. `DNT: 1`: suppressed, as today.
  2. The request has a session (`$request->hasSession()`): suppressed unless the cookie is `granted`.
     A missing or unknown value counts as `denied`.
  3. No session (API token, console, queue worker): sent, as today. Those events carry model name and ids
     only and touch no browser (D4).
- **Browser gate**, in `resources/js/lib/analytics.ts`: a module flag set by `setAnalyticsConsent(boolean)`,
  default `false`; `blocked()` checks it. Setting it to `false` calls `resetAnalytics()`.
- **Shared prop** `cookieConsent: { required: boolean, choice: 'granted' | 'denied' | null }`. `required` is
  true when `services.posthog.key` is set and the request does not send `DNT: 1`.
- **Banner:** a non-modal region fixed to the bottom, shown when `required` and `choice === null`. Two
  buttons of the same variant and size, and a link to `/legal/privacy`. No animation.
- **Changing the answer:** a "Cookie settings" button in the public footer and in the user menu, shown
  when `required`, opens the banner again.

### Create

| Path | Content |
| --- | --- |
| `app/Enums/CookieConsentChoice.php` | `Granted`, `Denied`, `#[TypeScript]` |
| `app/Support/Analytics/CookieConsent.php` | the cookie name constant, `choice(Request): ?CookieConsentChoice`, `required(Request): bool`. The only reader of the cookie |
| `app/Data/CookieConsentData.php` | `#[TypeScript]`: required, choice |
| `resources/js/lib/cookie-consent.ts` | write the cookie, call `setAnalyticsConsent`, hold the "opened again" state |
| `resources/js/components/cookie-consent.tsx` | the banner and an exported `CookieSettingsButton` |
| `resources/js/lib/cookie-consent.test.ts`, `tests/Feature/CookieConsentTest.php`, `tests/Browser/CookieConsentTest.php` | below |

### Edit

| Path | Change |
| --- | --- |
| `bootstrap/app.php` | add `cookie_consent` to `encryptCookies(except: [...])` |
| `app/Support/Analytics/DispatchesAnalytics.php` | the gate; update the docblock |
| `app/Http/Middleware/HandleInertiaRequests.php` | share `cookieConsent` |
| `resources/js/types/global.d.ts` | the prop type |
| `resources/js/lib/analytics.ts`, `analytics.test.ts` | the consent flag; existing cases that expect a call grant consent first |
| `resources/js/app.tsx` | call `setAnalyticsConsent(props.cookieConsent.choice === 'granted')` before `trackPageview` |
| `resources/js/components/public-shell.tsx`, `resources/js/components/app-shell.tsx`, `resources/js/layouts/auth-layout.tsx` | mount `<CookieConsent />` once in each |
| `resources/js/components/user-menu-content.tsx` | the settings entry |
| `lang/en/ui.php`, `lang/nl/ui.php` (shared) | a `cookies` group: `region`, `title`, `body`, `accept`, `decline`, `settings`, `privacy_link` |
| `content/legal/privacy.md` | a cookie list: session, XSRF token, `appearance`, `sidebar_state`, `cookie_consent` |
| `FEATURES.md` (shared) | the "Error reporting and analytics seams" item; the Interface section |
| `wiki/operations/ops-analytics.md` | a "Consent" section; correct the Do Not Track text where it changed |

After a choice the component calls `router.reload({ only: ['cookieConsent'] })`, so the prop is the one
source of truth and the banner closes from it.

### Tests

- Pest, `services.posthog.key` set, `Queue::fake()`: a session request that creates a tracked model queues
  nothing without the cookie, nothing with `denied`, nothing with `garbage`, one event with `granted`, and
  nothing with `granted` plus `DNT: 1`.
- An `/api/v1` write with a token still queues its event.
- The prop: `required` false with no key; false under DNT; the choice is read back.
- `AnalyticsTest`: where a case goes through HTTP and expects an event, send the cookie. Do not weaken it.
- Vitest: blocked by default; allowed after consent; `reset` on withdrawal.
- Browser: with a key set the banner shows on `/`, `/login` and `/dashboard`; decline hides it and survives
  a reload; "Cookie settings" brings it back; no CSP violation, using the pattern in `tests/Browser/CspTest.php`.

### Traps

- `usePage()` needs Inertia's page context. The `withApp` wrapper in `app.tsx` is outside it as far as its
  shape shows (not run), so do not mount the banner there. The `layout` option of `createInertiaApp` is
  skipped by a page that sets its own `.layout`, and many do.
- No `style` attribute on the banner, `transitionStyle()` included. With SSR on, a guest page would carry it
  in the HTML, where `style-src` without `unsafe-inline` refuses it.
- The Stripe webhook runs in the `web` group and has a session, so its events are suppressed. Accept it and
  write a `Known limit:` comment.
- Tests send the cookie with `withUnencryptedCookie()`. `withCookie()` encrypts it, and the value then reads
  as unknown, so as `denied`.
- `tests/Feature/ZeroKeyBootTest.php` must stay green: no key, no banner, no error.
- A developer who adds a browser analytics provider without PostHog must also make `required()` true, or the
  browser gate stays closed. Say so in the docblock.

### Contract criteria

| id | criterion | check |
| --- | --- | --- |
| F2-1 | 0 queued events without consent, 1 with it, 0 after withdrawal | `vendor/bin/pest tests/Feature/CookieConsentTest.php --compact --no-coverage` |
| F2-2 | No banner and no error with an empty `.env` | `vendor/bin/pest tests/Feature/ZeroKeyBootTest.php --compact --no-coverage` |
| F2-3 | Accept and decline use the same variant and size, and the banner loads with no CSP violation | `vendor/bin/pest tests/Browser/CookieConsentTest.php --compact --no-coverage` |
| F2-4 | `SetContentSecurityPolicy.php` and `config/security.php` are unchanged | `git diff --exit-code 630a794 -- app/Http/Middleware/SetContentSecurityPolicy.php config/security.php` |
| F2-5 | The browser gate is closed by default | `bun run test:js` |

---

## F3. Disable and re-enable a user

### Goal

A platform admin turns an account off and on from the users page. Off means no web session, no API or MCP
access and no billed seat. Everything the person owns stays.

### Deepen

1. *What a professional adds:* every credential the account holds is checked, not only the web session; two
   admins acting at once cannot lock everybody out; the action can be undone without loss.
2. *Rawest material:* the readers of `is_active` (`EnsureUserIsActive`, `PlanSeatGuard`,
   `StartImpersonation`, `viewApiDocs`, `StripeWebhookController`) and the paths that never read it.
3. *Instruments:* Pest with a real bearer token; `bin/prove-control.sh` on the token check.
4. *Outside check:* the same token gets 200, then 401 after disable, then 200 after re-enable.

### Package decision

None. `users.is_active` and its middleware exist; the ban packages would add a second source of truth.

### Schema

No schema change. Who and when is in the audit log.

### What disabling does

| Thing | Behaviour |
| --- | --- |
| Web sessions | Rows deleted (database driver); `EnsureUserIsActive` ends any other session on its next request |
| Remember-me | `remember_token` rotated |
| API and MCP tokens | Refused with 401 while disabled, **not revoked**, so re-enabling restores integrations (D5) |
| Passkeys, social accounts, 2FA, password | Kept. A sign-in ends at the login page with the existing message |
| Impersonation by the target | Their open `ImpersonationLog` rows get `ended_at`; the session ends on its next request |
| Invitations they sent, invitations to them | Untouched |
| Seats | `RecountOrganizationSeats` for each organization with an active membership |
| Audit | One platform entry (`organization_id` null, `log_name` admin) with the admin as causer |

### Create

| Path | Content |
| --- | --- |
| `app/Actions/DisableUser.php` | `handle(User $admin, User $target): void` |
| `app/Actions/EnableUser.php` | `handle(User $admin, User $target): void` |
| `app/Http/Requests/UpdateUserStatusRequest.php` | `'is_active' => ['required', 'boolean']` |
| `app/Http/Controllers/Admin/AdminUserController.php` | `update()`: picks the action, flashes a toast, returns `back()` |
| `tests/Feature/Controllers/AdminUserStatusTest.php` | below |

`DisableUser::handle`, inside `RowSecurity::bypass` and one `DB::transaction`, as `DeleteAccount` does:

1. Lock with one query, ordered by `id`: every `is_super_admin` user plus the target, `lockForUpdate()`.
2. From the locked rows: the admin must still be active and a super admin, else `AuthorizationException`.
   The target must be there, else `ModelNotFoundException`. The query keeps the soft-delete scope, so an
   account `DeleteAccount` anonymised is never found.
3. The target is the admin: `ValidationException` on `is_active`.
4. The target is a super admin and no other active super admin remains: `ValidationException`.
5. Already disabled: return, with no audit entry.
6. Save `is_active` false and a new `remember_token`; delete the session rows; end open impersonation logs
   through the model, so the audit bridge sees it.
7. Write the `Activity`: event `updated`, properties `['user_id' => ..., 'is_active' => false]`.
8. Dispatch the recounts (the job is already `afterCommit`).

`EnableUser` runs steps 1, 2, 5, 7 and 8 with the value turned round. It does not call
`SeatGuard::assertCanAdd` (D6).

### Edit

| Path | Change |
| --- | --- |
| `routes/web.php` (shared) | in the admin group: `Route::patch('admin/users/{user}', [AdminUserController::class, 'update'])->whereUuid('user')->middleware(['not-impersonating', HandlePrecognitiveRequests::class])->name('admin.users.update')` |
| `app/Providers/AppServiceProvider.php` (shared with F4) | after `Sanctum::usePersonalAccessTokenModel`: `Sanctum::authenticateAccessTokensUsing(...)` returning `$isValid && $token->tokenable instanceof User && $token->tokenable->is_active` |
| `app/Http/Middleware/EnsureUserIsActive.php` | also end the impersonation when the **impersonator** is inactive or gone |
| `app/Actions/AssertNotLastActiveOwner.php` | count other owners whose account is active (see traps) |
| `app/Admin/AdminResources.php` | users page: an `is_active` column and a Boolean filter, as webhook endpoints have |
| `resources/js/pages/admin/index.tsx` | on `page === 'users'`, an action column; `useConfirm()` first, then `router.patch(..., { only: ['list'] })`; no button on your own row |
| `lang/en/ui.php`, `lang/nl/ui.php` (shared) | an `admin_users` group: actions, confirm texts, toasts, errors. The disable text says API tokens stop working |
| `FEATURES.md` (shared) | "Admin control plane" and "Where to find these": the route and both actions |
| `wiki/operations/ops-admin-area.md`, `wiki/operations/ops-api-tokens.md` | what disabling does |

### Tests

- Disable, then the target's next web request goes to login; session rows are gone; the token changed.
- One bearer token: 200, 401 while disabled, 200 after re-enable. The row's `revoked_at` stays null.
- Yourself: refused. An organization admin: 404. While impersonating: 403.
- Two super admins: A disables B; B, now inactive, cannot disable A when the action is called directly.
- A `DeleteAccount` user: the route is a 404, `EnableUser` throws, `is_active` stays false.
- A disabled admin who was impersonating loses that session on the next request, and the log is closed.
- Disabling twice writes one audit entry. The entry holds no email or name.
- A recount is dispatched for each active membership on both actions, and `PlanSeatGuard::activeMembers` moves by one.
- Owner guard: with owners A (disabled) and B, B cannot leave, and A's membership can be removed.

### Traps

- **API access ignores `is_active` today.** `EnsureTokenMatchesOrganization` checks only `revoked_at`.
  The Sanctum callback covers `/api/v1` and `/mcp` in one place.
- **An impersonating admin's session row carries the target's user id**, so deleting rows by `user_id`
  misses it, and `EnsureUserIsActive` reads only the impersonated user.
- **`AssertNotLastActiveOwner` counts disabled owners.** Do not just add an `is_active` filter to
  `activeOwnerCount() > 1`: with A disabled, removing A would then be refused while B is active. Count the
  *other* active owners and require at least one.
- That guard also decides removal, suspension, demotion and account deletion in every organization, so its
  change reaches beyond this feature (D11).
- Never use `withTrashed()` on this route or in either action.
- Disabling an organization's only owner is allowed and can be undone (D7).
- Two exact-match edits in `config/install.php` target `admin/index.tsx` (the `grantCredit` import and the
  `page === 'organizations'` block). Leave those lines as they are.
- `users.is_active` is not in `config/audit.php`, so the action must write its own entry.
- An open websocket stays connected until it reconnects. Write a `Known limit:` comment.

### Contract criteria

| id | criterion | check |
| --- | --- | --- |
| F3-1 | A disabled user's web session and token both stop, and the token works again after re-enable | `vendor/bin/pest tests/Feature/Controllers/AdminUserStatusTest.php --compact --no-coverage` |
| F3-2 | No path leaves zero active platform admins | same file |
| F3-3 | An anonymised account cannot be re-enabled by route or by action | same file |
| F3-4 | Every change writes exactly one audit entry and the chain verifies | `vendor/bin/pest tests/Feature/Controllers/AdminUserStatusTest.php tests/Feature/AuditChainTest.php --compact --no-coverage` |
| F3-5 | Existing owner-guard behaviour holds | `vendor/bin/pest tests/Feature/OrganizationLeaveTest.php tests/Unit/Actions/OrganizationMembershipLifecycleTest.php tests/Feature/Controllers/OrganizationMemberControllerTest.php tests/Feature/GdprDeleteTest.php --compact --no-coverage` |

---

## F4. Microsoft (Entra ID) sign-in

### Goal

A Microsoft button beside Google and GitHub that cannot be used to take over an account by setting
somebody else's address in a tenant the attacker controls.

### History

Commit `47bf1b7` (2026-11-18, "feat(auth): drop Microsoft social login") removed an earlier attempt. The
driver was configured but `vouchesFor()` had no rule for it, so every new identity was refused. This spec
adds the missing rule. The owner confirms that Microsoft is wanted again (D8).

### Deepen

1. *What a professional adds:* the email counts only when a signed claim says its domain is verified; the
   account is keyed on tenant and object id, never on an email.
2. *Rawest material:* the provider source at tag 5.0.0 and Microsoft's own pages, read raw.
3. *Instruments:* a unit test that signs its own ID token with a throwaway RSA key and serves the keys from
   a Guzzle mock; `bin/prove-control.sh` on the `xms_edov` rule.
4. *Outside check:* a sign-in with a real Entra app registration (manual, owner).

### What Microsoft says

- MSRC, 2023-06, "Potential Risk of Privilege Escalation in Azure AD Applications": an attacker can falsify
  the `email` claim, and the address is not guaranteed to be verified.
  `https://www.microsoft.com/en-us/msrc/blog/2023/06/potential-risk-of-privilege-escalation-in-azure-ad-applications`
- Claims validation: never use `email`, `preferred_username` or `unique_name` to decide access; use `tid` and
  `oid` as a combined key. `https://learn.microsoft.com/en-us/entra/identity-platform/claims-validation`
- `xms_edov`: "Boolean value indicating whether the user's email domain owner has been verified." It needs the
  `email` claim to be present. `https://learn.microsoft.com/en-us/entra/identity-platform/optional-claims-reference`
- Unverified addresses are removed from claims by default, **except** for single-tenant apps and for some
  existing multi-tenant apps. `https://learn.microsoft.com/en-us/graph/applications-authenticationbehaviors`
- The old "migrate off email claim" page now redirects to the documentation landing page; its text was not read.

### The rule

1. The identity key is `"{tid}:{oid}"` from the validated ID token, stored in
   `social_accounts.provider_user_id`. An identity that is already linked signs in on that key alone.
2. For a new identity, the address is the ID token's `email` claim. Never `userPrincipalName`, never Graph's
   `mail`.
3. The address counts as verified only when `xms_edov` is `true`, `1`, `"1"` or `"true"`. A missing claim, or
   anything else, is refused with the existing 403. This applies in single-tenant mode too, because
   Microsoft does not strip unverified addresses there.
4. A verified address follows the same path as Google: it links to a verified local account, or creates one.
   An unverified local account is still refused.
5. When `MICROSOFT_TENANT` is a tenant id, `tid` must equal it.

Rule 4 still uses an email to find an account once, at first link, which is looser than Microsoft's advice.
The claim attests domain ownership, and a domain's owner can already receive this kit's magic links and
password resets for it. D9 offers the stricter choice.

### Tenant configuration

`MICROSOFT_TENANT`, default `organizations`: any work or school account, no personal accounts, which suits a
B2B product. A tenant id (GUID) limits sign-in to one company. `common` adds personal accounts. A tenant
*domain name* is not supported: `tid` is a GUID, so rule 5 refuses every sign-in.

### Schema

No schema change. `provider_user_id` is a `string`; two GUIDs and a colon take 73 characters.

### Create

| Path | Content |
| --- | --- |
| `app/Support/Socialite/MicrosoftProvider.php` | extends `SocialiteProviders\Microsoft\Provider` |
| `tests/Unit/Support/MicrosoftProviderTest.php` | below |

`MicrosoftProvider`:

- `protected $scopes = ['openid', 'profile', 'email', 'User.Read'];`
- Overrides `mapUserToObject(array $user)`: takes `$this->getClaims()`; throws `InvalidStateException` when
  the claims, `tid` or `oid` are missing, or when rule 5 fails; returns the user with `id` set to `tid:oid`,
  `email` set to the claim or `''`, and `tid`, `oid` and `xms_edov` from the claims merged into the raw array.

This keeps `SocialAuthController` unchanged and lets `LinkSocialAccount` read `getRaw()`, as it does for Google.

### Edit

| Path | Change |
| --- | --- |
| `composer.json`, `composer.lock` | `composer require socialiteproviders/microsoft:^5.0` |
| `config/services.php` (shared) | `microsoft`: `client_id`, `client_secret` (both default `''`), `redirect` as an **absolute** URL, `rtrim((string) env('APP_URL', 'http://localhost'), '/').'/auth/microsoft/callback'`, `tenant` (blank env falls back to `organizations`), `validate_id_token` `true`, `guzzle` with `connect_timeout` 5 and `timeout` 10 |
| `.env.example` (shared) | `MICROSOFT_CLIENT_ID=`, `MICROSOFT_CLIENT_SECRET=`, `MICROSOFT_TENANT=organizations`, after the GitHub keys |
| `app/Providers/AppServiceProvider.php` (shared with F3) | `Event::listen` for `SocialiteWasCalled`: `extendSocialite('microsoft', MicrosoftProvider::class)` |
| `app/Actions/EnabledSocialProviders.php` | `PROVIDERS` gains `microsoft` |
| `app/Actions/LinkSocialAccount.php` | a `'microsoft'` arm in `vouchesFor()` for rule 3; update the docblock |
| `resources/js/pages/session/create.tsx` (shared with F1) | `providerLabels` gains Microsoft |
| `app/Console/Commands/DoctorCommand.php` | `services.microsoft.client_id` in the social login row |
| `lang/en/ui.php`, `lang/nl/ui.php` (shared) | `site.value_auth_body` names Microsoft |
| `README.md`, `SETUP.md` | env rows; the app registration steps below |
| `FEATURES.md` (shared), `wiki/features/authentication.md`, `wiki/domains/auth-drivers.md` | the Social login row, the "Brokered SSO driver" row and its wiki section, the provider list, the rule |
| `tests/Feature/Console/DoctorTest.php`, `tests/Feature/ZeroKeyBootTest.php`, `tests/Unit/Actions/EnabledSocialProvidersTest.php` | restore the lines `47bf1b7` removed |

Setup steps for `SETUP.md`: register the app; choose single tenant or multitenant to match
`MICROSOFT_TENANT`; add the redirect URI; create a secret; add the optional claims `email` and `xms_edov` to
the **ID token** in the manifest (`optionalClaims.idToken`). Without `xms_edov`, every new sign-in is refused.
Whether the portal's Token configuration screen lists `xms_edov`: not checked, so the steps use the manifest.

### Tests

- Unit, with a signed token: claims are mapped to `tid:oid` and the claim's email; a missing `oid`, a wrong
  signature, a wrong audience and an unknown key each throw; a configured tenant id refuses another `tid`.
- The UPN and Graph `mail` are a victim's address and `email` is absent: refused.
- `email` is a victim's address and `xms_edov` is absent, `false`, `0` or `"false"`: 403, no user, no link.
- `xms_edov` true: links to a verified account, creates a new one, refuses an unverified local account.
- The same `oid` under another `tid` is a different identity.
- An already linked identity signs in with no `email` claim.
- A user with two-factor on still goes to the challenge.
- With blank keys the button is absent and both routes are 404.

### Traps

- The package's `getEmail()` returns the **user principal name**, and `getRaw()` is the Graph response with
  no claims in it. Adding `microsoft` to `PROVIDERS` with the stock driver would link on the wrong field.
- Without `validate_id_token`, an unknown signing key makes `getClaims()` return null and sign-in continues.
  Keep it on, and still throw on null claims.
- The manager's config reader drops a `scopes` key (`ConfigRetriever::fromServices` returns a fixed set), so
  the `email` scope goes in the subclass and not in `config/services.php`.
- The manager resolves a relative `redirect` with `URL::to()`, so with the **request's** host, where Socialite
  uses `app.url`. On an organization subdomain or custom domain Microsoft would refuse the unregistered
  address. Hence the absolute URL. Test it with a request on another host.
- The manager's service provider is auto-discovered; `bootstrap/providers.php` needs no edit.
- With `organizations` or `common`, the package puts the token's own `tid` into the expected issuer, so the
  issuer check limits nothing by tenant. That is why rule 3 exists.
- `MicrosoftProvider` uses its own Guzzle client. `Http::preventStrayRequests()` does not cover it, so tests
  must inject a mock client.
- The form in which `xms_edov` arrives in real tokens is not checked; the documentation says Boolean. The
  accepted list covers the usual encodings and nothing ambiguous.
- Never log the claims or the ID token.

### Contract criteria

| id | criterion | check |
| --- | --- | --- |
| F4-1 | No Microsoft identity without a true `xms_edov` links or creates an account | `vendor/bin/pest tests/Unit/Actions/LinkSocialAccountTest.php tests/Feature/Controllers/SocialAuthControllerTest.php --compact --no-coverage` |
| F4-2 | The UPN and Graph `mail` are never used as the address | `vendor/bin/pest tests/Unit/Support/MicrosoftProviderTest.php --compact --no-coverage` |
| F4-3 | A tampered, foreign-audience or unknown-key ID token never signs anybody in | same file |
| F4-4 | Google and GitHub behave as before | `vendor/bin/pest tests/Feature/Controllers/SocialAuthControllerTest.php --compact --no-coverage` |
| F4-5 | The application boots with blank Microsoft keys | `vendor/bin/pest tests/Feature/ZeroKeyBootTest.php --compact --no-coverage` |
| F4-6 | A real tenant signs in, and one without the optional claim is refused | manual: owner, with an Entra app registration |

---

## 3. Conflict map

| | F1 | F2 | F3 | F4 |
| --- | --- | --- | --- | --- |
| **F1** | | **same worker, in order** | parallel | parallel |
| **F2** | `public-shell.tsx`, `privacy.md`, link to `legal.show` | | parallel | parallel |
| **F3** | `routes/web.php` (different groups) | none beyond the common files | | parallel |
| **F4** | `session/create.tsx` (different lines), `wiki/features/authentication.md` | none beyond the common files | `AppServiceProvider.php` (different lines) | |

- Common to all four: `FEATURES.md`, `lang/en/ui.php`, `lang/nl/ui.php`, the status file. Each adds in its own
  place, so conflicts are textual.
- `generated.d.ts`: F1 and F2 change it. Regenerate after each merge; never resolve it by hand.
- `CreateUser.php` is edited by F1 only. F4 reaches it through `LinkSocialAccount` and gets the acceptance
  rows with no code of its own.
- Only F1 has a migration, so only its worktree needs its own database.
- Merge order: F4, F3, then F1 and F2. After F4 and F1 are both in, add one test: a first Microsoft sign-in
  writes two acceptance rows.
- `todo/specs/b2b-additions-billing.md` is planned beside this one. Its pricing page and revenue page may meet
  F1 and F2 in `public-shell.tsx` and `SitemapController.php`, F3 in `routes/web.php` and `admin/index.tsx`,
  and all four in the common files. The integrator compares both maps before cutting worktrees.
- One reviewer per finished diff. F3 and F4 also get a security review, since both decide who gets in.

## 4. Decisions for the owner

| Id | Question | Default |
| --- | --- | --- |
| D0 | Approve the `legal_acceptances` table as written in F1? | yes |
| D1 | Ask existing users to accept a new version? | No. New signups only; announce material changes |
| D2 | Is a notice under the social buttons enough for a first social sign-in, or a screen with a checkbox before the account is made? | The notice. The screen is stronger evidence and costs a held identity plus one more step |
| D3 | Show the cookie banner only when analytics is configured? | Yes. The other cookies keep the session, theme and sidebar working |
| D4 | Keep sending server events that no browser caused (API, console, queue)? | Yes. They carry ids only |
| D5 | On disable, block API tokens or revoke them? | Block. Revoking cannot be undone and breaks integrations |
| D6 | May re-enabling put an organization over its seat limit? | Yes, and the seats are recounted. Otherwise one full organization blocks a platform decision |
| D7 | May an admin disable an organization's only owner? | Yes. It is reversible |
| D8 | Bring Microsoft back after `47bf1b7` removed it? | Yes, with the rule in F4 |
| D9 | May a Microsoft identity with a verified domain link to an existing account? | Yes, as Google does. The stricter choice refuses, and those users cannot use Microsoft, because the kit has no "connect an account" screen |
| D10 | Which tenant default? | `organizations` |
| D11 | Stop counting a disabled owner as an active owner in `AssertNotLastActiveOwner`? | Yes. Otherwise the last working owner can leave an organization whose other owner is disabled |

The legal wording and the choices in D2 to D4 are not legal advice. Have them checked before launch.

## 5. Not checked

- `composer require --dry-run` for the Microsoft package, and any PHP command in this session.
- The live database schema: read from migrations, not from the database.
- `vanilla-cookieconsent` under the kit's CSP; the source of `whitecube/laravel-cookie-consent`.
- A real Entra sign-in and the encoding of `xms_edov` in a real token.
- Whether `usePage()` fails in the `withApp` wrapper. The spec avoids the question.
