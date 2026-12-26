<?php

declare(strict_types=1);

use App\Billing\ApiRequestMeter;

return [

    /*
    |--------------------------------------------------------------------------
    | Billing Enabled
    |--------------------------------------------------------------------------
    |
    | Billing is live only when a Stripe secret is set. Without one every
    | organization is on the default plan and no plan lookup touches the
    | subscriptions table.
    |
    */

    'enabled' => filled(env('STRIPE_SECRET')),

    /*
    |--------------------------------------------------------------------------
    | Default Plan
    |--------------------------------------------------------------------------
    |
    | The plan of every organization without a live subscription. Personal
    | organizations stay on it when `exempt_personal` is true.
    |
    */

    'default_plan' => 'free',

    'exempt_personal' => true,

    /*
    |--------------------------------------------------------------------------
    | Past-due Grace
    |--------------------------------------------------------------------------
    |
    | Days a past-due or incomplete subscription keeps working, with a banner,
    | before the organization turns read-only.
    |
    */

    'past_due_grace_days' => 7,

    /*
    |--------------------------------------------------------------------------
    | Plans
    |--------------------------------------------------------------------------
    |
    | Keyed by plan key. `features` maps a KnownFeatures value to a boolean; a
    | feature a plan does not list falls through to config/features.php.
    | `max_seats` null means unlimited. `api_rate_tier` names a tier from
    | config/api.php; null means the default tier. `ai_credit_micros` is the AI
    | credit granted per paid billing period, by interval.
    |
    | `trial_days` is the free trial a first-time subscriber gets at Checkout;
    | null or 0 means none, and anything else must be 3 or more. The optional
    | `ai_credit_micros.trial` is the AI credit a trial grants; without it the
    | monthly amount is prorated to the trial length.
    |
    | `amounts` is what the public pricing page shows: the list price of one
    | seat for one interval, in micros, before tax and discounts. Blank means
    | unknown and shows "Price shown at checkout", never 0. Stripe is not asked,
    | so change the price in Stripe and here together.
    |
    */

    'plans' => [
        'free' => [
            'name' => 'Free',
            'stripe_prices' => [
                'monthly' => null,
                'yearly' => null,
            ],
            'included_seats' => 3,
            'max_seats' => 5,
            'amounts' => ['monthly' => 0, 'yearly' => 0],
            'features' => [],
            'api_rate_tier' => null,
            'ai_credit_micros' => ['monthly' => 0, 'yearly' => 0],
            'trial_days' => null,
        ],
        'pro' => [
            'name' => 'Pro',
            'stripe_prices' => [
                'monthly' => env('STRIPE_PRICE_PRO_MONTHLY'),
                'yearly' => env('STRIPE_PRICE_PRO_YEARLY'),
            ],
            'included_seats' => 10,
            'max_seats' => null,
            'amounts' => [
                'monthly' => env('BILLING_PRO_AMOUNT_MICROS_MONTHLY'),
                'yearly' => env('BILLING_PRO_AMOUNT_MICROS_YEARLY'),
            ],
            'metered_prices' => [
                'api_requests' => [
                    'monthly' => env('STRIPE_PRICE_PRO_API_REQUESTS_MONTHLY'),
                    'yearly' => env('STRIPE_PRICE_PRO_API_REQUESTS_YEARLY'),
                ],
            ],
            'features' => [
                'ai-assist-enabled' => true,
                'ai-briefing-enabled' => true,
            ],
            'api_rate_tier' => 'pro',
            'ai_credit_micros' => [
                'monthly' => (int) env('BILLING_PRO_AI_CREDIT_MICROS_MONTHLY', 20_000_000),
                'yearly' => (int) env('BILLING_PRO_AI_CREDIT_MICROS_YEARLY', 240_000_000),
            ],
            'trial_days' => env('BILLING_PRO_TRIAL_DAYS'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Meters
    |--------------------------------------------------------------------------
    |
    | Usage billed on top of a plan, keyed by meter. `event_name` is the event
    | name of the Stripe Billing Meter and `source` the UsageMeter that counts
    | it. A plan's `metered_prices` names the usage price per interval. A meter
    | is off for a plan and interval unless both are set, and then Checkout
    | sends the plan price alone. Stripe holds any free allowance, as a
    | zero-price first tier.
    |
    */

    'meters' => [
        'api_requests' => [
            'event_name' => env('STRIPE_METER_API_REQUESTS'),
            'source' => ApiRequestMeter::class,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Credit Packs
    |--------------------------------------------------------------------------
    |
    | One-off AI credit top-ups, keyed by pack. `credit_micros` is what a paid
    | checkout grants. A pack without a `stripe_price` is hidden and cannot be
    | bought.
    |
    */

    'credit_packs' => [
        'small' => [
            'name' => 'AI credit 10',
            'credit_micros' => 10_000_000,
            'stripe_price' => env('STRIPE_PRICE_AI_PACK_SMALL'),
        ],
        'large' => [
            'name' => 'AI credit 50',
            'credit_micros' => 50_000_000,
            'stripe_price' => env('STRIPE_PRICE_AI_PACK_LARGE'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | AI Credit Auto Top-up
    |--------------------------------------------------------------------------
    |
    | An organization can let the app buy a credit pack when its balance runs
    | low. `enabled` is the platform switch, off until `BILLING_AI_AUTO_TOP_UP`
    | is set. `max_per_month` caps the charges an organization may choose per
    | calendar month, `thresholds_micros` are the balances it can pick, and
    | `terms_version` is stored with each consent.
    |
    */

    'auto_top_up' => [
        'enabled' => (bool) env('BILLING_AI_AUTO_TOP_UP', false),
        'max_per_month' => 10,
        'thresholds_micros' => [5_000_000, 10_000_000, 25_000_000, 50_000_000],
        'terms_version' => '2026-12',
    ],

    /*
    |--------------------------------------------------------------------------
    | Seats
    |--------------------------------------------------------------------------
    |
    | `seat_counts` says what takes a seat against the plan's `max_seats`:
    | pending invitations do, suspended members do not. `seat_sync_minimum` is
    | the lowest quantity ever sent to Stripe, because a subscription cannot
    | go below one. `prorate` decides whether a quantity change is prorated.
    |
    */

    'seat_counts' => [
        'pending_invitations' => true,
        'suspended_members' => false,
    ],

    'seat_sync_minimum' => 1,

    'prorate' => true,

    /*
    |--------------------------------------------------------------------------
    | Tax
    |--------------------------------------------------------------------------
    |
    | `enabled` turns on Stripe Tax and tax ID collection at Checkout. It needs
    | a Stripe Tax registration and a `tax_behavior` on every price, both set in
    | the Stripe dashboard.
    |
    */

    'tax' => [
        'enabled' => filter_var(env('BILLING_TAX_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
    ],

];
