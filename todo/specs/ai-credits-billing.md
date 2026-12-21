# AI credits in Cashier billing

Owner decisions (2026-12-22, settled): plan grant per billing period plus one-off
top-up packs; zero-balance hard stop, enforced only while billing is enabled;
the monthly AI budget cap stays separate and a pack does not lift it; credits
roll over with no expiry.

## Schema (approved)

`ai_credit_ledger`, edited in its create migration in place (kit data is
disposable):

- `external_reference` `string(255)` nullable: the Stripe id that caused a
  grant, `in_…` for a plan grant, `cs_…` for a pack. Null for debits, starter
  credit and admin grants.
- `unique(['organization_id', 'external_reference'])`. Nulls do not collide.

No new foreign key; the organization cascade stays; RLS already covers the table.

## Config

`config/billing.php`:

```php
'plans' => [
    'free' => [..., 'ai_credit_micros' => ['monthly' => 0, 'yearly' => 0]],
    'pro'  => [..., 'ai_credit_micros' => [
        'monthly' => (int) env('BILLING_PRO_AI_CREDIT_MICROS_MONTHLY', 20_000_000),
        'yearly'  => (int) env('BILLING_PRO_AI_CREDIT_MICROS_YEARLY', 240_000_000),
    ]],
],
'credit_packs' => [
    'small' => ['name' => 'AI credit 10', 'credit_micros' => 10_000_000, 'stripe_price' => env('STRIPE_PRICE_AI_PACK_SMALL')],
    'large' => ['name' => 'AI credit 50', 'credit_micros' => 50_000_000, 'stripe_price' => env('STRIPE_PRICE_AI_PACK_LARGE')],
],
```

A pack without a price is hidden and fails validation. `config/ai.php`
`credits` gains `'enforce_balance' => null` (null follows `billing.enabled`);
rewrite the "Nothing blocks on a zero balance yet" comment. New env keys go in
`.env.example`, blank.

## Tasks (run in order; they share files)

### A. Zero-balance stop

`app/Support/AiQuota.php`, `config/ai.php`, `lang/en/ui.php`, AI quota tests.
When enforcement is on, refuse a run when balance minus held reservations minus
the estimate goes below zero, with its own i18n reason. The monthly budget cap
stays as is.

Done: `vendor/bin/pest tests/Feature/Ai --no-coverage`

### B. Ledger reference and idempotent grant

The ledger migration, `app/Models/AiCreditLedgerEntry.php` (`post()` parameter,
casts, `@property`), `app/Actions/GrantAiCredits.php` (new optional
`?string $externalReference`), the factory, `tests/Feature/Ai/AiCreditTest.php`.
`GrantAiCredits` returns the existing row when one with that reference exists
for the organization, and also catches `UniqueConstraintViolationException`
from the insert and returns the existing row.

Done: `vendor/bin/pest tests/Feature/Ai/AiCreditTest.php tests/Unit/Conventions --no-coverage`

### C. Plan grant on a paid invoice

`app/Billing/Plan.php` (`aiCreditMicros(interval)`), `config/billing.php`, new
`app/Actions/GrantPlanCredits.php`, `app/Http/Controllers/StripeWebhookController.php`
(override `handleInvoicePaymentSucceeded`: parent first, then grant),
`tests/Support/StripePayloads.php`, new `tests/Feature/Billing/PlanCreditGrantTest.php`.
Grant for `billing_reason` `subscription_create` or `subscription_cycle`, and for
`subscription_update` (a plan or interval switch) only when the invoice has a line
with `proration` false and a positive amount; a proration-only update (seat change)
grants nothing (`app/Actions/GrantPlanCredits.php`).
Resolve the plan with `PlanCatalog::forPrice()` from the invoice line price
(not `CurrentPlan`, which is cached); the interval is the matched
`stripe_prices` key; the reference is the invoice id; seat quantity does not
change the amount. Tests: grants once; replay under a new event id grants
nothing; proration, unknown price and free plan grant nothing.

Done: `vendor/bin/pest tests/Feature/Billing --no-coverage`

### D. Credit packs

- `BillingGateway::paymentCheckoutUrl(Organization, string $price, array $metadata, string $successUrl, string $cancelUrl): string`
  in the interface, `CashierBillingGateway` (Cashier `checkout([$price => 1], ['metadata' => ...])`,
  covered with `FakeStripeHttpClient`) and `tests/Support/FakeBillingGateway.php`.
- New `app/Billing/CreditPackCatalog.php`, `app/Actions/StartCreditPackCheckout.php`
  (audit `billing_pack_checkout_started`), `app/Http/Requests/StartCreditPackCheckoutRequest.php`
  (same 404 and `manageBilling` authorization as `StartBillingCheckoutRequest`),
  `app/Http/Controllers/OrganizationBillingCreditPackController.php`, route
  `POST settings/billing/credit-packs` named `organization-billing.credit-pack`.
  Return URLs are `route('organization-billing.show')`.
- Webhook: `handleCheckoutSessionCompleted` and `handleCheckoutSessionAsyncPaymentSucceeded`
  grant only when `mode === 'payment'` and `payment_status === 'paid'`; pack key
  from session metadata, amount from config, reference is the session id. Add
  both types to `RecordBillingEvent::AUDITED`.
- `BillingSummaryData` and `OrganizationBillingController` pass the balance and
  packs; `resources/js/pages/organization-billing/show.tsx` gets a credits card
  (balance, buy buttons); strings under `billing.credits.*` in `lang/en/ui.php`.

Done: `vendor/bin/pest tests/Feature/Billing tests/Feature/Controllers --no-coverage && bun run test:types`

## Docs

- `FEATURES.md`: delete the "Billing for AI spend" Not included row; describe
  plan grants, packs, the zero-balance stop and idempotency in the billing and
  AI sections.
- `wiki/operations/ops-billing.md` (Stripe events to subscribe, env keys),
  `wiki/domains/billing-plans.md`, `wiki/domains/ai-metering-and-quotas.md`.
- `.ai/rules/billing.md` paths for the new files (and the billing row of
  `.ai/rules/index.md`), plus: "A credit grant from Stripe carries its Stripe
  id as `external_reference`; never grant without it." `.ai/rules/ai.md`: the
  balance stop. Regenerate generated agent files if a guideline changes.

## Gate

`composer verify` exits 0.
