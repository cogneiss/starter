<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * How Stripe answered a request to collect an automatic top-up invoice.
 * `Refused` is a decline or a bank that wants the person present; an unknown
 * outcome is never a case, the gateway throws instead.
 */
enum AutoTopUpCharge: string
{
    case Paid = 'paid';
    case Refused = 'refused';
    case Processing = 'processing';
}
