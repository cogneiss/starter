<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Why an automatic top-up stopped: on a setting it is the reason the choice
 * was switched off, on an attempt the reason it failed.
 */
enum AiAutoTopUpStop: string
{
    case PaymentRefused = 'payment_refused';
    case CardMissing = 'card_missing';
    case PackUnavailable = 'pack_unavailable';
    case Unconfirmed = 'unconfirmed';
}
