---
type: plan
status: draft
tags: [billing, pricing, notifications, metering, revenue, admin]
relatedTo: [todo/b2b-additions-billing.status.json, todo/specs/b2b-gaps.md, todo/specs/ai-credits-billing.md, FEATURES.md, wiki/operations/ops-billing.md, wiki/domains/billing-plans.md]
---

# Plan: B2B additions, billing (pricing page, payment-failed mail, metering, revenue)

Written on 2026-12-26 against `feat/b2b-additions` at `630a794`. Nothing here has been built or run.
The schema in section 4 and the defaults in section 9 need the owner's yes before a migration is made.
"Not checked" marks a claim nobody has verified.

## 1. Summary

| Id | Goal | Wave | Depends on | Schema | Tier |
| --- | --- | --- | --- | --- | --- |
| P1 | Public `/pricing` from the plan catalog; display amounts and `PlanLine` in the catalog | 1 | none | none | sonnet |
| P2 | Mail and in-app notice to owners when an invoice payment fails, once per invoice | 1 | none | none | sonnet |
| P4 | `/admin/revenue`: MRR, churn and a daily snapshot | 2 | P1 | 1 table, 1 column | sonnet |
| P3 | Metered prices through Stripe Billing Meters, off until configured | 2 | P1 | 1 table | sonnet |

Ids match the feature numbers in the request. No composer or npm package is added.

## 2. Facts the design rests on

- `config/billing.php` holds Stripe price ids only. It has no display amount.
- `app/Actions/StartBillingCheckout.php` sends quantity = active members, at least 1. The licensed price is
  therefore charged per member. `included_seats` is display text: nothing subtracts it from the quantity.
- Installed: `laravel/cashier` v16.12.0, `stripe/stripe-php` v21.3.3, `recharts` ^3.11.3.
- Cashier's webhook controller sets `subscriptions.stripe_price` and `quantity` to null when a subscription has
  more than one item (`$isSinglePrice`). It never fills `subscription_items.meter_id` or `meter_event_name`.
- `Subscription::updateQuantity($quantity)` throws on a multi-price subscription. `updateQuantity($quantity, $price)` works.
- `Billable::reportMeterEvent($event, $quantity, $options)` posts to Stripe's v2 meter events, and `$options` may
  override `identifier` and set `timestamp`. `SubscriptionItem::reportUsage` hard-codes a random identifier, so do not use it.
- Stripe docs, read 2026-12-26:
  - Meter event identifiers are unique within a rolling 24 hours. Timestamps may be 35 days old at most. One
    concurrent call per customer per meter (`/api/v2/billing/meter-events/create`, `/billing/subscriptions/usage-based/recording-usage-api`).
  - An invoice finalises 1 hour after the period ends by default, up to 72 hours. Later usage is accepted and never
    billed (`/billing/subscriptions/usage-based/configure-grace-period`).
  - Checkout cannot create mixed-interval subscriptions (`/billing/subscriptions/mixed-interval`).
  - In the customer portal a customer can cancel, but not update, a subscription with usage-based billing or multiple
    products (`/customer-management`).
  - Smart Retries can run for up to 2 months (`/billing/revenue-recovery/smart-retries`).
- `.env.example` ships `CASHIER_CURRENCY=` blank, and `env()` then returns `''`, not `usd`. `Intl.NumberFormat` throws on `''`.

## 3. Package research

Read from `repo.packagist.org/p2/*.json`, `packagist.org` and `registry.npmjs.org` on 2026-12-26. No entry carries an abandoned flag.

| Package | Latest, date | Laravel / PHP constraint | Verdict |
| --- | --- | --- | --- |
| `laravel/cashier` | v16.12.0, 2026-12-08 | illuminate ^12 or ^13, php ^8.2 | Installed. Used by P2, P3 and P4 |
| `recharts` | 3.11.3, 2026-11-29 | react 16 to 19 | Installed. Used by P4 |
| `spatie/laravel-sitemap` | 8.2.2, 2026-12-18 | ^12 or ^13, php ^8.4 | Compatible, not needed: `SitemapController` already builds the file |
| `artesaos/seotools` | v1.4.1, 2026-03-28 | ^10 to ^13, php ^8.1 | Not needed: `resources/js/components/seo.tsx` exists |
| `moneyphp/money` | v4.10.1, 2026-12-16 | php 8.3 to 8.6 | Not needed: the kit stores integer micros, and `resources/js/components/value/money.tsx` formats |
| `spatie/laravel-stripe-webhooks` | 3.12.3, 2026-12-15 | ^8 to ^13 | Rejected: a second webhook receiver beside Cashier's |
| `impruthvi/cashier-dunning` | v0.6.0, 2026-11-06 | ^12 or ^13 | Rejected: a replay tool for tests, 3 downloads a month |
| `moneo/laravel-usage-limiter` | v1.0.0, 2026-02-16 | ^11 or ^12 | Rejected: no Laravel 13 |
| `vimatech/laravel-quotas` | v2.0.0, 2026-12-17 | ^12 or ^13, php ^8.3 | Rejected: quotas, not Stripe reporting; 34 downloads a month |
| `plusinfolab/cashier-saas-metrics` | v1, 2026-03-24 | ^11 or ^12, php ^8.4 | Rejected: no Laravel 13; 70 downloads a month |
| `amjadiqbal/filament-billing-console` | v1.0.0, 2026-10-23 | ^12 or ^13, needs Filament | Rejected: Filament is a non-goal in FEATURES.md |
| `spatie/laravel-stats` | 2.4.0, 2026-04-13 | ^12 or ^13, php ^8.2 | Compatible, rejected: a generic event counter with no MRR movement; it would add its own table |
| `flowframe/laravel-trend` | v0.5.0, 2026-03-23 | up to ^13 | Compatible, rejected: groups existing rows by date, and MRR history is not in any row |

`spatie/laravel-pricing` and `laravel/spark-stripe` are not on Packagist.

Cashier's `ConfirmPayment` notification does not fit P2. It is sent on `invoice.payment_action_required`, needs
`Notifiable` on the billable, and links to `cashier.payment`, a route `Cashier::ignoreRoutes()` removes here.

## 4. Schema design (needs a yes)

P1 and P2: no schema change.

### P3: `usage_reports`

```text
usage_reports              organization-owned
  id                uuid               primary key; also Stripe's event identifier
  organization_id   uuid               not null, references organizations, cascade on delete
  meter             string             not null (key in config billing.meters)
  window_start      timestamp          not null, inclusive
  window_end        timestamp          not null, exclusive
  quantity          unsignedBigInteger not null, frozen when the row is written
  attempted_at      timestamp          null (null = never sent)
  reported_at       timestamp          null (null = Stripe has not confirmed it)
  abandoned_at      timestamp          null (null = still worth sending; set when it is too old to resend safely)
  created_at, updated_at
  unique  (organization_id, meter, window_start)   also the index that leads with organization_id
  RLS     RowSecurity::protectTable
```

- Read by `billing:report-usage`: the newest window, and rows neither confirmed nor abandoned, per organization and meter.
- The rows go when the organization is deleted for good. Stripe keeps its own record.
- `down()` drops the policy, then the table.

### P4: `revenue_snapshots`, and one column on `subscriptions`

```text
revenue_snapshots          platform-owned, no organization_id, no RLS
  id                       uuid            primary key
  captured_on              date            not null, unique
  currency                 string(3)       not null
  mrr_micros               bigInteger      not null
  new_mrr_micros           bigInteger      not null, default 0
  expansion_mrr_micros     bigInteger      not null, default 0
  contraction_mrr_micros   bigInteger      not null, default 0
  churned_mrr_micros       bigInteger      not null, default 0
  paying_subscriptions     unsignedInteger not null
  new_subscriptions        unsignedInteger not null, default 0
  churned_subscriptions    unsignedInteger not null, default 0
  trialing_subscriptions   unsignedInteger not null, default 0
  unpriced_subscriptions   unsignedInteger not null, default 0
  created_at, updated_at
  unique  (captured_on)

subscriptions              existing, organization-owned
  + snapshot_mrr_micros    bigInteger      not null, default 0 (0 = not paying at the last snapshot)
```

- Read by the revenue page over a date range, and by the next snapshot, which reads the newest row.
- Totals survive an organization purge because they name no organization.
- A constant default needs no backfill. `down()` drops the column and the table.

Why a table: price and quantity on `subscriptions` are overwritten in place, and a purge deletes the row, so past MRR
cannot be derived. Trial churn cannot be derived either: Cashier clears `trial_ends_at` when a subscription is
deleted, so a lapsed trial looks like a lost customer. The column fixes that, because a trial never had MRR.

## 5. Shared-file strategy

| File | P1 | P2 | P3 | P4 | Rule |
| --- | --- | --- | --- | --- | --- |
| `routes/web.php` | public route | | | admin route | P4 goes above `admin/{page}` |
| `routes/console.php` | | | 1 line | 1 line | Put each beside `billing:sync-seats` |
| `config/billing.php` | `amounts` | | `meters`, `metered_prices` | | P3 rebases on P1 |
| `config/install.php` | x | x | x | x | Append new entries at the end of each `billing` list |
| `.env.example` | 2 keys | | 3 keys | | Keep `BILLING_TAX_ENABLED=false` last: the prune cut ends there |
| `lang/{en,nl}/ui.php` | `billing.pricing` | `billing.payment_failed` | `billing.usage` | `billing.revenue` | One nested block each, inside `billing`, so the existing cut removes it |
| `FEATURES.md` `### Billing` | x | x | x | x | One bold paragraph each. No new heading |
| `wiki/operations/ops-billing.md`, `wiki/domains/billing-plans.md` | x | x | x | x | Extend them. No new page |
| `resources/js/types/generated.d.ts` | x | | x | x | Regenerate after every rebase, never merge by hand |
| `config/conventions.php` | | | model | model | Separate lines |
| `config/audit.php` | | | model | | Only P3 |
| `tests/Feature/ZeroKeyBootTest.php` | x | | | x | Separate lines |
| `app/Http/Controllers/StripeWebhookController.php` | | x | | | Only P2 edits it |
| `app/Listeners/RecordBillingEvent.php`, `app/Actions/GrantPlanCredits.php` | | | x | | Only P3 edits them |

`tests/Feature/FeaturesPageTest.php` expects 25 feature pages and `tests/Feature/SitemapTest.php` expects 25 and 101. A
new FEATURES heading or wiki page breaks those counts.

The integrator creates `todo/b2b-additions-billing.status.json` (section 8) and commits it before any worktree is made.
Each worker changes only its own item, through `bin/recheck-status` (section 6).

### Conflict map

- **P1 and P2: parallel.** They share only append-only files.
- **P2 and P3: two workers.** P3 reports usage from a schedule and does not touch the webhook controller. P3 also waits for P1; P2 does not.
- **P3 and P4: parallel after P1 merges.** Both use `PlanLine` from P1. Merge P4 first, then rebase P3, which changes the most billing readers.
- **P1 before P3 and P4: required.** Both read the catalog shape P1 adds.

Overlap with `todo/specs/b2b-additions-access.md`: its F1 and F2 also edit `public-shell.tsx`, `SitemapController.php` or
`HandleInertiaRequests.php`, as P1 does. Merge P1 and those two one at a time. In the sitemap, append the pricing entry at the end:
`SitemapTest` reads `$xml->url[1]` by position.

## 6. Rules every worker loads

- Read `AGENTS.md`, `.ai/rules/index.md` and each rule file it maps to your paths. Load the `billing` skill. P3 and P4
  also load `database-design`; P4 loads `platform-ops`; P1 and P4 load `ux-kit` and `inertia-react-development`.
- Classes are `final`, with `declare(strict_types=1)`. Coverage and type coverage must be 100%.
- Run `composer typescript:generate` after a Data class changes, and commit the output. Then run `vendor/bin/pint --dirty --format agent`.
- `en` and `nl` get the same keys. No colour literal, and no hard-coded duration.
- Never log, audit or queue a Stripe payload, key, customer id or card detail.
- Name each new Data type `Billing…`. The generated types look sorted by name today (the generator's rule: not checked), so it should land inside the
  existing prune range, from `BillingPlan` to `BillingSummary`. Check that with the manifest tests.
- Add each new class name to `install.layers.billing.symbols`. Without it the completeness test cannot see a leftover.
- When the build is green, run `bin/recheck-status --only=<your id> todo/b2b-additions-billing.status.json`. It runs the command and
  writes the status. Commit that file with the code: the commit hook refuses a `feat` without it.
- `php artisan wiki:audit` compares with committed files, so commit once before you trust its result.

## 7. Task specs

### P1: Public pricing page

**Goal.** A visitor sees every plan, its price and what it includes, from the catalog Checkout uses.

**Deepen.**
1. A professional makes sure the advertised price cannot be silently missing or wrong, and says what the unit is.
2. Raw material: `config/billing.php` and the quantity `StartBillingCheckout` sends.
3. Instruments: Inertia assertions, the zero-key sweep, the locale parity test, the browser accessibility test.
4. Outside check: `PricingPageTest` and the pruned-tree run.

**Package.** None. `Seo`, `PublicShell`, `Money` and `SitemapController` cover it.

**Amount source (P4 reuses it).** Add `amounts` to each plan: `['monthly' => micros|null, 'yearly' => micros|null]`, the list
price of one seat for one interval, before tax and discounts. `free` is 0 and 0. `pro` reads
`BILLING_PRO_AMOUNT_MICROS_MONTHLY` and `BILLING_PRO_AMOUNT_MICROS_YEARLY`. Blank is null, meaning "unknown", never 0.
The lost alternative was reading prices from Stripe. It puts a network call behind a public page and needs a cache and a
failure state. Known limit: nobody compares the amount with Stripe's price; the ops page tells the operator to change both.

**Behaviour.**
- `GET /pricing`, name `pricing`, is 404 while `billing.enabled` is false. The nav link, footer link and sitemap entry use the same flag.
- Plans shown: the default plan plus every `purchasable()` plan, in catalog order. An interval without a Stripe price is not offered.
- A null amount shows "Price shown at checkout". A set amount shows "per member, per month" or "per member, per year".
- Show `maxSeats`, or "Unlimited members". Do not show `includedSeats`: next to a per-member price it reads as free seats, which is not how Checkout charges.
- List the plan's `true` features by translated label, and trial days when set.
- A monthly/yearly toggle in client state, as a labelled radio group. No data is filtered in React.
- Call to action: a guest goes to `register`. A signed-in user whose `organization.billing_enabled` is true goes to
  `organization-billing.show`, and anyone else to `dashboard`. No plan is carried in the URL.
- Price ids never reach the browser.

**`PlanLine`.** New `app/Billing/PlanLine.php`, readonly: `Plan $plan`, `string $interval`, `string $price`, `int $quantity`.
Add `PlanCatalog::lineFor(Subscription $subscription): ?PlanLine`:
- If `stripe_price` is set, use it and the subscription's `quantity` (null counts as 1).
- If it is null, take the first item whose price is in the catalog, with that item's quantity.
- If nothing matches, return null.

`CurrentPlan::resolve` and `StripeSeatSync::sync` read through it. Behaviour for single-price subscriptions must not change:
an unknown price still logs the warning and gives the default plan, and seat sync falls back to the subscription's quantity.

**Create.**
- `app/Http/Controllers/PricingController.php` (invokable), `app/Data/BillingPricingPlanData.php`, `app/Billing/PlanLine.php`
- `resources/js/pages/pricing.tsx`
- `tests/Feature/Billing/PricingPageTest.php`, `tests/Unit/Billing/PlanLineTest.php`

**Edit.**
- `config/billing.php`, `.env.example`
- `app/Billing/Plan.php`: `amountsMicros` and `amountMicros(string $interval): ?int`. Refuse negatives by returning null.
- `app/Billing/PlanCatalog.php`: `lineFor()`, and `currency()`, which returns the upper-case Cashier currency and `USD` when it is blank.
- `app/Billing/CurrentPlan.php`, `app/Billing/StripeSeatSync.php`
- `app/Data/BillingStandingData.php`: add `bool $enabled`. `app/Http/Middleware/HandleInertiaRequests.php`: pass it as the first argument, before the `standing` argument and on the same line. The existing cut ends at `->handle($organization)),`, so nothing may follow that call.
- `resources/js/components/public-shell.tsx`: header and footer link when `billing.enabled`.
- `app/Http/Controllers/SitemapController.php`, `routes/web.php`, `lang/en/ui.php`, `lang/nl/ui.php`, `config/install.php`
- `tests/Unit/Billing/PlanCatalogTest.php`, `tests/Feature/SitemapTest.php`
- `tests/Feature/ZeroKeyBootTest.php`: exclude `/pricing` from the signed-in sweep, then assert it is 404, as `/settings/billing` does.
- `FEATURES.md` (line 307 says "no pricing page", plus the route list below it), the two wiki pages, and the "Add a plan" step in `.ai/skills/billing/SKILL.md`.

**Prune manifest.**
- `delete`: `app/Http/Controllers/PricingController.php`, `app/Data/BillingPricingPlanData.php`, `resources/js/pages/pricing.tsx`. `app/Billing` and `tests/Feature/Billing` already cover the rest.
- `symbols`: `PricingController`, `BillingPricingPlan`, `PlanLine`.
- `env`: the two amount keys.
- `edit`: `routes/web.php` (import and route), `SitemapController.php`, `public-shell.tsx` (import, link, footer link, prop), `ZeroKeyBootTest.php`, and the sitemap test cases if they stay in `SitemapTest.php`.

**Tests.** Billing on lists free and pro in order; billing off is 404 with no link flag and no sitemap entry; a null amount is
null, not 0; no `price_` string in the response; a plan without prices is hidden unless it is the default; blank currency gives
`USD`; every feature key in the catalog has a label in both locales; `lineFor` with one price, two prices in either order, and none known.

**Done-check.**
```bash
vendor/bin/pest tests/Feature/Billing tests/Unit/Billing tests/Feature/SitemapTest.php tests/Feature/ZeroKeyBootTest.php tests/Unit/LocaleKeyParityTest.php tests/Unit/TypeScriptGenerationTest.php tests/Unit/Support/InstallWizardManifestTest.php tests/Unit/Support/InstallManifestCompletenessTest.php tests/Feature/FeaturesCoverageTest.php tests/Feature/FeaturesPathsTest.php tests/Feature/FeaturesPageTest.php tests/Feature/AgentDocPathsTest.php --compact --no-coverage && bun run test:types && php artisan wiki:lint && php artisan wiki:audit && jq -e '(.stale | length) == 0 and (.orphaned | length) == 0' wiki/_meta/audit.json
```

**Contract.**

| id | criterion | check |
| --- | --- | --- |
| c1 | With billing on, `/pricing` is 200 and lists the default and purchasable plans in catalog order | `vendor/bin/pest tests/Feature/Billing/PricingPageTest.php` |
| c2 | With billing off, the route is 404 and the sitemap omits it | same file |
| c3 | A blank amount is null in the props and never 0 | same file |
| c4 | No Stripe price id appears in the response body | same file |
| c5 | Plan and seat behaviour for single-price subscriptions is unchanged | `vendor/bin/pest tests/Feature/Billing/SeatSyncTest.php tests/Feature/Billing/PlanFeatureResolutionTest.php` |
| c6 | The pruned tree passes | `composer test:prune` |

**Traps.**
- The zero-key sweep hits every GET route without a parameter. A 404 there fails unless it is excluded.
- `SubscriptionFactory` creates no items, so `lineFor` must not depend on items when `stripe_price` is set.
- `resources/js/components/value/money.tsx` takes units, not micros. Divide by 1,000,000 and pass `currency` and `locale`.
- Load `items` eagerly wherever `lineFor` runs in a loop.

### P2: Payment-failed notice to owners

**Goal.** Owners hear about a failed invoice payment once, with a link to fix it.

**Deepen.**
1. A professional dedupes by invoice, since each Stripe retry is a new event id, and leaves out the first checkout payment, where the buyer is already looking at the error.
2. Raw material: Cashier's `WebhookController` and signed event bodies from `tests/Support/StripePayloads.php`.
3. Instruments: signed webhook posts, `Notification::fake()`, a canary string in the payload.
4. Outside check: `PaymentFailedNoticeTest`.

**Package.** None. Cashier's `ConfirmPayment` does not fit (section 3).

**Behaviour.** `handleInvoicePaymentFailed` in `StripeWebhookController`:
1. Read `data.object.id`, `customer`, `billing_reason` and `next_payment_attempt`. If the invoice id or organization is missing, acknowledge and stop.
2. Skip when `billing_reason` is `subscription_create`, or when Cashier's `invoiceIsOnSessionCheckout($payload)` is true.
3. Skip an archived organization (`trashed()`): its members cannot use the billing page.
4. Recipients come from `trialNoticeRecipients`, renamed `billingNoticeRecipients` and shared by both notices.
5. Claim `$organization->cacheKey("payment-failed:{$invoiceId}")` with `Cache::add` for 90 days. That outlasts the 2-month maximum of Smart Retries.
6. Send. On an exception, release the claim and rethrow, exactly as the trial notice does.

The audit entry is unchanged: `RecordBillingEvent` still writes one per event, retries included.

`app/Notifications/PaymentFailedNotification.php` is queued. Its constructor takes the organization name and a nullable
next-attempt date, nothing else, because queued arguments are stored in `jobs` and `failed_jobs`.
- `via()` returns `$notifiable->channelsFor(self::class, ['mail', 'database'])`.
- The mail has a subject, one line, the next attempt date when known, and a button to `organization-billing.show`. It has no amount, card detail or Stripe link.
- `toDatabase()` returns `title` and `url`, like `OrganizationInvitationNotification`.

Known limit, to write as a comment: the claim is a cache entry, so clearing the cache can cause one repeat. A repeat is
harmless, and a table for it is not worth it.

**Schema.** None.

**Create.** `app/Notifications/PaymentFailedNotification.php`, `tests/Feature/Billing/PaymentFailedNoticeTest.php`.

**Edit.**
- `app/Http/Controllers/StripeWebhookController.php`
- `app/Models/User.php`: `'payment_failed_notification' => ['mail', 'database']` in `NOTIFICATION_CHANNELS`.
- `resources/js/pages/user-notification-preference/edit.tsx`: a label.
- `tests/Feature/NotificationPreferenceTest.php`: build the expected matrix and payload from `User::NOTIFICATION_CHANNELS`, so the test also holds in a pruned tree.
- `lang/en/ui.php`, `lang/nl/ui.php`, `config/install.php`
- `FEATURES.md`; `wiki/operations/ops-billing.md`, whose "changes nothing" sentence is now wrong; `.ai/rules/billing.md`: one rule, "a payment-failed notice is claimed per invoice id".

**Prune manifest.** `delete`: the notification. `symbols`: `PaymentFailedNotification`, `payment_failed_notification`. `edit`: the line in `User.php` and the label line in `edit.tsx`.

**Tests.** One failure notifies every active owner; a second event id for the same invoice sends nothing; another invoice sends
again; `subscription_create` sends nothing; mail switched off leaves the in-app notice; both off sends nothing; no owner falls
back to the earliest active member; a deactivated owner gets nothing; a failed send releases the claim; a canary in the
payload is absent from the serialized notification, the audit row and the log.

**Done-check.**
```bash
vendor/bin/pest tests/Feature/Billing tests/Feature/NotificationPreferenceTest.php tests/Unit/Models/UserTest.php tests/Unit/LocaleKeyParityTest.php tests/Unit/Support/InstallWizardManifestTest.php tests/Unit/Support/InstallManifestCompletenessTest.php tests/Feature/FeaturesCoverageTest.php tests/Feature/FeaturesPathsTest.php tests/Feature/FeaturesPageTest.php tests/Feature/AgentDocPathsTest.php --compact --no-coverage && bun run test:types && php artisan wiki:lint && php artisan wiki:audit && jq -e '(.stale | length) == 0 and (.orphaned | length) == 0' wiki/_meta/audit.json
```

**Contract.**

| id | criterion | check |
| --- | --- | --- |
| c1 | Two events with different ids for one invoice send exactly one notice per owner | `vendor/bin/pest tests/Feature/Billing/PaymentFailedNoticeTest.php` |
| c2 | A channel a person switched off is not used | same file |
| c3 | A first checkout payment sends nothing | same file |
| c4 | A payload canary is absent from the log, audit row and queued notification | same file |
| c5 | A failed send lets Stripe's retry send it | same file |
| c6 | The preferences form still validates and saves | `vendor/bin/pest tests/Feature/NotificationPreferenceTest.php` |

**Traps.**
- The preference key is `Str::snake(class_basename())`. Renaming the class changes the key.
- `UpdateUserNotificationPreferenceRequest` requires every channel, so a test that posts one notification fails after this change.
- The 24-hour `stripe-event:` key does not dedupe retries.
- Whether Stripe sends `invoice.payment_failed` for a declined card inside Checkout: not checked. The skip is safe either way.

### P3: Metered billing

**Goal.** A plan can carry a usage price, and the application reports usage to Stripe without losing or doubling it.

**Deepen.**
1. A professional treats usage as a ledger: frozen windows, stable identifiers, and a defined answer for "did that call arrive?".
2. Raw material: `api_request_logs` rows and Stripe's meter event contract.
3. Instruments: `FakeStripeHttpClient` for the request body, a crash simulated between send and confirm, `bin/check-migrations`.
4. Outside check: the sum of `usage_reports.quantity` equals the count of billable log rows. In Stripe test mode, compare with the meter's event summary.

**Package.** None. Cashier v16.12.0 has `meteredPrice()` and `reportMeterEvent()`.

**What is metered.** Default: API requests, already logged per organization by `LogApiRequest`. Billable means every logged
request except status 402, 429 and 5xx. AI usage is not a candidate: prepaid AI credit already charges for it.

**How the price attaches.** Default: a second item on the `default` subscription, with the same interval as the plan price.
One Checkout, one invoice, one payment method. The costs:
- Checkout cannot mix intervals, so a yearly plan needs a yearly usage price. With that blank, yearly customers are not charged for usage.
- The portal cannot change the plan of a subscription with usage-based billing. The customer can still cancel and update the card.

The alternative is a separate monthly subscription created by the server. It keeps portal plan changes. It also needs a payment
method copied from the first subscription (not checked), and type filters in `CurrentPlan` and `ResolveBillingStanding`, and
coupled cancel, resume and purge. It is rejected unless the owner needs portal plan changes together with metering.

**Seam.**
- `app/Billing/UsageMeter.php`, an interface: `count(Organization $organization, CarbonInterface $from, CarbonInterface $until): int`, start inclusive and end exclusive.
- `app/Billing/ApiRequestMeter.php` implements it with a scoped `ApiRequestLog` query.
- `config/billing.php`: `'meters' => ['api_requests' => ['event_name' => env('STRIPE_METER_API_REQUESTS'), 'source' => ApiRequestMeter::class]]`.
- Per plan: `'metered_prices' => ['api_requests' => ['monthly' => env('STRIPE_PRICE_PRO_API_REQUESTS_MONTHLY'), 'yearly' => env('STRIPE_PRICE_PRO_API_REQUESTS_YEARLY')]]`.
- A meter is off for a plan and interval unless both its event name and that price are set. All are blank by default, and then Checkout is byte-for-byte what it is today.
- A free allowance is a zero-price first tier on the Stripe price. The kit does not compute it.

**Gateway.** In the interface, the Cashier adapter and the fake:
- `checkoutUrl(..., ?int $trialDays = null, array $meteredPrices = [])`. Set the quantity on the plan price first, then call `meteredPrice()` for each. `quantity()` without a price throws once there are two items.
- `reportUsage(Organization $organization, string $eventName, int $quantity, string $identifier, CarbonInterface $at): void`, through `reportMeterEvent` with `identifier` and an RFC 3339 `timestamp`.
- `updateQuantity`: with more than one item, pass the plan price from `PlanCatalog::lineFor`. The single-item call stays as it is.

**Reporting.** `app/Actions/ReportOrganizationUsage.php`, run per organization by `billing:report-usage`, hourly at minute 5, `withoutOverlapping()`:
1. Skip unless billing is on, `billsThroughStripe()` is true, and an `active` or `past_due` `default` subscription has an item whose price is a configured metered price. Include archived organizations: they pay until the period ends.
2. First retry rows that are neither confirmed nor abandoned, with their stored quantity, identifier and timestamp. If `attempted_at` is more than 23 hours old, do not resend: Stripe no longer dedupes it. Set `abandoned_at`, call `report()` once with the row id, and exit 1 for that run only. Later windows still run, and an abandoned row is never picked up again. An operator settles it by hand from the row and Stripe's event summary.
3. The next window starts at the latest of: the last `window_end`, the subscription's `created_at`, its `trial_ends_at`, and the `created_at` of the matching usage item (usage from before the item was added is never billed). It ends at the current full hour. Rows from step 2 are settled before the checks in step 1 apply, so a half-sent row is retried or abandoned even after the subscription, the item or the event name is gone.
4. Count. If the count is 0, write nothing.
5. Insert the row and commit. Set `attempted_at`, send, then set `reported_at`.
6. The event timestamp is `window_end` minus 1 second.

One window covers everything since the last report. After an outage the backlog lands in the current billing period and is not lost to a finalised invoice.
An hour that spans a renewal is billed to the new period, so no event misses the 1-hour grace.

**Make the existing readers multi-price-safe.** `CurrentPlan` and `StripeSeatSync` are done in P1. P3 changes:
- `GrantPlanCredits`: use the first line whose price is in the catalog, not `lines.data.0`. The update branch must ignore metered lines too.
- `RecordBillingEvent`: record the price and quantity of the catalog line, and fall back to the first line.
- Put the shared lookup in `PlanCatalog`. It reads both `price.id` and `pricing.price_details.price`.

**Create.**
- `app/Billing/UsageMeter.php`, `app/Billing/ApiRequestMeter.php`, `app/Actions/ReportOrganizationUsage.php`
- `app/Console/Commands/ReportUsageCommand.php`, `app/Models/UsageReport.php` (`BelongsToOrganization`, `HasUuids`, `#[NoTrack]`), `database/factories/UsageReportFactory.php`
- `database/migrations/2026_12_27_000200_create_usage_reports_table.php`
- `tests/Feature/Billing/MeteredCheckoutTest.php`, `tests/Feature/Billing/UsageReportTest.php`, `tests/Feature/Billing/MultiPriceSubscriptionTest.php`

**Edit.**
- `config/billing.php`, `.env.example`, `routes/console.php`, `config/install.php`
- `config/conventions.php`: `UsageReport` in `non_resource_models`, with a reason.
- `config/audit.php`: `UsageReport` in `models`, in alphabetical order. `tests/Feature/AuditLogTest.php` demands an exact match with every `BelongsToOrganization` model.
- `app/Billing/{Plan,PlanCatalog,BillingGateway,CashierBillingGateway}.php`, `app/Actions/StartBillingCheckout.php`
- `app/Actions/GrantPlanCredits.php`, `app/Listeners/RecordBillingEvent.php`
- `app/Data/BillingPricingPlanData.php` and `app/Data/BillingPlanData.php`: `bool $metered`. `app/Data/BillingSummaryData.php`: `bool $metered`, placed before `onTrial`.
- `resources/js/pages/pricing.tsx` and `resources/js/pages/organization-billing/show.tsx`: say that API requests are billed on top, and that the portal cannot change a metered plan.
- `tests/Support/FakeBillingGateway.php`, `tests/Support/FakeStripeHttpClient.php` (answer `/v2/billing/meter_events`), `lang/en/ui.php`, `lang/nl/ui.php`
- `FEATURES.md` (feature paragraph and command table), both wiki pages, `.ai/rules/billing.md`, `.ai/skills/billing/SKILL.md` ("Add a meter").

**Prune manifest.** `delete`: the action, command, model, factory and migration. `symbols`: `UsageReport`, `usage_reports`,
`ReportOrganizationUsage`, `ReportUsageCommand`. `env`: the three keys. `edit`: `routes/console.php`, and the import and entry in both `config/conventions.php` and `config/audit.php`.
The AI layer deletes `GrantPlanCredits`; check that `--no-ai` alone still passes, because `RecordBillingEvent` stays.

**Tests.** Blank config sends the same Checkout body as before; a metered line has no quantity; yearly without a yearly usage
price has one line; plan, seats and credit grant hold with two items in either order; 402, 429 and 5xx are not counted; window
edges are not counted twice; a crash after sending retries with the same identifier and quantity; an attempt older than 23 hours is abandoned, exits 1 once, and does not block the next window;
trial usage is not reported; one organization's error does not stop the next; another organization's requests are never counted.

**Done-check.**
```bash
vendor/bin/pest tests/Feature/Billing tests/Unit/Billing tests/Feature/Console/SyncSeatsCommandTest.php tests/Unit/Conventions tests/Feature/AuditLogTest.php tests/Unit/LocaleKeyParityTest.php tests/Unit/TypeScriptGenerationTest.php tests/Unit/Support/InstallWizardManifestTest.php tests/Unit/Support/InstallManifestCompletenessTest.php tests/Feature/FeaturesCoverageTest.php tests/Feature/FeaturesPathsTest.php tests/Feature/FeaturesPageTest.php tests/Feature/AgentDocPathsTest.php --compact --no-coverage && bin/check-migrations && bun run test:types && php artisan wiki:lint && php artisan wiki:audit && jq -e '(.stale | length) == 0 and (.orphaned | length) == 0' wiki/_meta/audit.json
```

**Contract.**

| id | criterion | check |
| --- | --- | --- |
| c1 | With every meter key blank, the Checkout request body is unchanged and no usage call is made | `vendor/bin/pest tests/Feature/Billing/MeteredCheckoutTest.php` |
| c2 | A two-item subscription keeps its plan, seat sync and credit grant, in either item order | `vendor/bin/pest tests/Feature/Billing/MultiPriceSubscriptionTest.php` |
| c3 | Reported quantity equals the billable log rows in the covered time, exactly | `vendor/bin/pest tests/Feature/Billing/UsageReportTest.php` |
| c4 | A retry sends the same identifier and quantity | same file |
| c5 | No event is resent more than 23 hours after its first attempt | same file |
| c6 | The migration runs up, down and up on all three engines | `bin/check-migrations --strict` |
| c7 | The pruned trees pass | `composer test:prune` |

**Traps.**
- `subscription_items.meter_event_name` stays null for subscriptions the webhook creates. Take the event name from config.
- Requests are logged after the response. Never report the current, unfinished hour.
- `api:prune-logs` keeps `API_LOG_RETENTION_DAYS` (90). An outage longer than that loses usage.
- Keep a `BillingSummary` field from becoming the last one: the prune cut ends at `trialEndsAt`.
- Known limits to document: usage in the last partial hour before a cancellation is not billed, and a purge bills no final usage.
- Not checked, needs a Stripe test-mode key: the v2 endpoint with this account, Checkout with a licensed and a metered line in `classic` billing mode, and what Stripe does with usage during a trial.

### P4: Revenue metrics

**Goal.** A platform admin sees MRR now, how it moved, and churn.

**Deepen.**
1. A professional splits the change in MRR into new, expansion, contraction and churn, and makes the parts add up.
2. Raw material: `subscriptions` and `subscription_items` rows, not Stripe's dashboard.
3. Instruments: SQL over seeded rows, a query-count assertion, the reconciliation identity.
4. Outside check: for each snapshot after the first, MRR = previous MRR + new + expansion - contraction - churned, to the micro.

**Package.** None. `recharts` through `resources/js/components/ui/chart.tsx`.

**Definitions.** Put them on the page and in the wiki.
- MRR: list price per seat × quantity, for each `default` subscription that is `active` or `past_due` and has not ended. Yearly is divided by 12, rounded down. A subscription set to cancel counts until it ends.
- Excluded: trials, `unpaid`, `incomplete`, tax, discounts, credit packs and metered usage.
- Unpriced: a paying subscription whose plan or amount is unknown. It keeps its last counted value and is shown as a count, never as a silent 0.
- Customer churn, 30 days: churned subscriptions in the window / paying subscriptions at its start. Revenue churn is the same with MRR. With under 30 days of snapshots the page says "Not enough history".

**Snapshot.** `app/Actions/CaptureRevenueSnapshot.php`, run by `billing:snapshot-revenue` daily at 00:10, in one transaction:
1. If a row for today exists, stop.
2. Walk subscriptions by id in chunks, with `items`, across organizations (`RowSecurity::bypass` and `withoutOrganizationScope()`, with a comment).
3. Compare each current MRR with `snapshot_mrr_micros`. From 0 is new, more is expansion, less but above 0 is contraction. Store the new value, 0 included.
4. Churn is what remains: previous MRR + new + expansion - contraction - current MRR. The count works the same way. This still balances when a purge deleted a row.
5. The first snapshot ever is a baseline: every movement is 0.

A missed day rolls into the next snapshot. A change to `amounts` in config shows as expansion or contraction. No backfill is possible.

**Page.** `GET /admin/revenue`, name `admin.revenue`, inside the platform-admin group and above `admin/{page}`. It is 404 while billing is off.
Current figures are computed on request by the same calculator as the snapshot. The last 365 snapshots are a deferred prop with a skeleton and an
empty state. Two charts: MRR over time, and monthly movement grouped on the server. Each has a screen-reader summary, like `activity-chart.tsx`.
Write the `viewed` admin activity row, as `AdminHealthController` does.

**Create.**
- `app/Billing/RevenueCalculator.php`: `mrrMicros(Subscription): ?int`, and the current totals. This is the documented exception to "never read `subscriptions` for a plan": it goes through `PlanCatalog::lineFor` because `CurrentPlan` answers for one organization and is cached.
- `app/Actions/CaptureRevenueSnapshot.php`, `app/Actions/SummarizeRevenue.php`, `app/Console/Commands/SnapshotRevenueCommand.php`
- `app/Models/RevenueSnapshot.php` (`HasUuids`, `#[NoTrack]`, no organization scope), `database/factories/RevenueSnapshotFactory.php`
- `database/migrations/2026_12_27_000100_create_revenue_snapshots_table.php`, `database/migrations/2026_12_27_000110_add_snapshot_mrr_micros_to_subscriptions_table.php`
- `app/Http/Controllers/Admin/AdminRevenueController.php`, `app/Data/BillingRevenueData.php`, `app/Data/BillingRevenuePointData.php`
- `resources/js/pages/admin/revenue.tsx`, `resources/js/components/revenue-chart.tsx`
- `tests/Feature/Billing/RevenueSnapshotTest.php`, `tests/Feature/Billing/AdminRevenueTest.php`, `tests/Unit/Billing/RevenueCalculatorTest.php`

**Edit.**
- `routes/web.php`, `routes/console.php`, `config/install.php`, `lang/en/ui.php`, `lang/nl/ui.php`
- `config/conventions.php`: `RevenueSnapshot` in `non_resource_models`, with a reason.
- `resources/js/pages/admin/health.tsx`: a link when the shared `billing.enabled` is true.
- `tests/Feature/ZeroKeyBootTest.php`: exclude `/admin/revenue` from the signed-in sweep; assert 404 for an admin with blank keys.
- `FEATURES.md` (feature paragraph and command table), `wiki/operations/ops-billing.md`, `.ai/rules/billing.md` (the exception above).

**Prune manifest.** `delete`: every created file outside `app/Billing`, `tests/Feature/Billing` and `tests/Unit/Billing`. `symbols`: `RevenueSnapshot`,
`revenue_snapshots`, `RevenueCalculator`, `SummarizeRevenue`, `BillingRevenue`, `AdminRevenueController`, `snapshot_mrr_micros`. `edit`: `routes/web.php`,
`routes/console.php`, `config/conventions.php`, `health.tsx`, `ZeroKeyBootTest.php`.

**Tests.** Monthly, yearly and multi-seat MRR; a two-item subscription counts the plan item only; trials excluded, and a lapsed trial is not churn;
past due counted, unpaid not; an unpriced plan is counted as unpriced; each movement; the identity across several days, one of them with a purge;
a second run on one day changes nothing; the baseline; `updated_at` untouched; a non-admin gets 404; the page query count does not grow from 5 to 50 subscriptions.

**Done-check.**
```bash
vendor/bin/pest tests/Feature/Billing tests/Unit/Billing tests/Feature/Controllers/AdminAccessTest.php tests/Feature/ZeroKeyBootTest.php tests/Unit/Conventions tests/Feature/AuditLogTest.php tests/Unit/LocaleKeyParityTest.php tests/Unit/TypeScriptGenerationTest.php tests/Unit/Support/InstallWizardManifestTest.php tests/Unit/Support/InstallManifestCompletenessTest.php tests/Feature/FeaturesCoverageTest.php tests/Feature/FeaturesPathsTest.php tests/Feature/FeaturesPageTest.php tests/Feature/AgentDocPathsTest.php --compact --no-coverage && bin/check-migrations && bun run test:types && php artisan wiki:lint && php artisan wiki:audit && jq -e '(.stale | length) == 0 and (.orphaned | length) == 0' wiki/_meta/audit.json
```

**Contract.**

| id | criterion | check |
| --- | --- | --- |
| c1 | The reconciliation identity holds to the micro for every snapshot after the first | `vendor/bin/pest tests/Feature/Billing/RevenueSnapshotTest.php` |
| c2 | A trial that lapses is never churn | same file |
| c3 | Capturing does not change any `subscriptions.updated_at` | same file |
| c4 | A second run on one day writes nothing | same file |
| c5 | The page is 404 for a non-admin, and for an admin while billing is off | `vendor/bin/pest tests/Feature/Billing/AdminRevenueTest.php` |
| c6 | An unknown amount shows as unpriced, never as 0 MRR alone | same file |
| c7 | The pruned tree passes | `composer test:prune` |

**Traps.**
- `ResolveBillingStanding` starts the past-due grace clock at `subscriptions.updated_at`. Write `snapshot_mrr_micros` with `toBase()->update()`, which does not touch timestamps. An Eloquent save would extend the grace period every day.
- `admin/{page}` catches `/admin/revenue` if the new route comes after it.
- Without the bypass, row-level security returns nothing and MRR reads 0.
- The movement columns are micros. Convert to units only for display.

## 8. Status items

New file `todo/b2b-additions-billing.status.json`, created by the integrator. Use the shape of `todo/not-included-followups.status.json`:
`created`, `order_note`, `plan`, `phases[]`. Copy each done-check as it stands.

| id | name | wave | depends_on | status | command |
| --- | --- | --- | --- | --- | --- |
| P1 | Public pricing page from the plan catalog, with display amounts and a multi-price-safe plan line | 1 | [] | failing | P1 done-check |
| P2 | Owners are told once per invoice that a payment failed, within their notification preferences | 1 | [] | failing | P2 done-check |
| P4 | Platform revenue page: MRR, movement and churn from a daily snapshot that reconciles | 2 | [P1] | failing | P4 done-check |
| P3 | Metered prices and hourly usage reporting through Stripe Billing Meters, off by default | 2 | [P1] | failing | P3 done-check |
| V | Full gate and pruned trees | 3 | [P1, P2, P3, P4] | failing | `COMPOSER_PROCESS_TIMEOUT=0 composer verify && composer test:prune` |

## 9. Owner decisions

| # | Question | Default | Cost of the default |
| --- | --- | --- | --- |
| 1 | Approve the schema in section 4? | Yes | Two tables and one column |
| 2 | Where do display amounts come from? | Config, in micros per seat | The operator changes the price in Stripe and in env |
| 3 | Is the price per member, with no free included seats? | Yes, as Checkout charges today | `included_seats` stays off the pricing page |
| 4 | What is metered? | API requests, without 402, 429 and 5xx | Other 4xx responses are billable |
| 5 | How does the usage price attach? | A second item on the plan's subscription | Metered customers cannot change plan in the portal |
| 6 | Is usage during a trial free? | Yes | API usage in a trial earns nothing |
| 7 | One notice per failed invoice, or one per retry? | One per invoice | No reminder before the organization turns read-only; the banner still shows |
| 8 | May owners switch the payment-failed notice off? | Yes, mail and in-app separately | If every owner opts out, only the banner is left |
| 9 | Does past-due revenue count in MRR? | Yes, until Stripe marks it unpaid or canceled | MRR includes money at risk |

## 10. Final verification

1. Merge order: P1 and P2 in either order, then P4, then P3. Regenerate types after each merge.
2. `COMPOSER_PROCESS_TIMEOUT=0 composer verify`, then `composer test:prune`.
3. Needs the owner's Stripe test key; no test reaches Stripe. Start a metered Checkout, make API requests, run `billing:report-usage`, and compare
   the meter's event summary with `usage_reports`. Fail a renewal with a Stripe test card and confirm one mail across retries.
4. Before turning metering on in production, set the invoice finalisation grace period to 72 hours in the Stripe dashboard. It covers a scheduler outage.
