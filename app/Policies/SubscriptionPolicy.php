<?php

declare(strict_types=1);

namespace App\Policies;

/**
 * A subscription is written by the Stripe webhook and read through the billing
 * settings page, never as a record of its own. Until that page lands no user
 * reads, lists or edits one, so the policy grants nothing and every ability is
 * denied; the billing page's own gate (`billing.manage`) is where access opens.
 */
final readonly class SubscriptionPolicy {}
