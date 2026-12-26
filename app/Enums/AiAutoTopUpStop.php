<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Why an automatic top-up stopped: on a setting it is the reason the choice
 * was switched off, on an attempt the reason it failed. `NoLongerDue` is only
 * ever an attempt's reason: the choice was already off or the balance already
 * refilled, so nothing was switched off. The last three are only ever a
 * setting's reason: it no longer qualified, and nothing was charged.
 */
enum AiAutoTopUpStop: string
{
    case PaymentRefused = 'payment_refused';
    case CardMissing = 'card_missing';
    case PackUnavailable = 'pack_unavailable';
    case Unconfirmed = 'unconfirmed';
    case NoLongerDue = 'no_longer_due';
    case ConsentMissing = 'consent_missing';
    case SubscriptionInactive = 'subscription_inactive';
    case ThresholdAboveCredit = 'threshold_above_credit';
}
