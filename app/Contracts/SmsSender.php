<?php

declare(strict_types=1);

namespace App\Contracts;

use Throwable;

/**
 * Whatever this deployment uses to text a phone number.
 *
 * Known limit: there is no country allow list. A paid driver needs one against
 * SMS pumping before it goes live.
 */
interface SmsSender
{
    /**
     * Whether this driver may be used here. An unavailable driver hides the
     * feature that depends on it.
     */
    public function isAvailable(): bool;

    /**
     * @throws Throwable when the provider refuses
     */
    public function send(string $to, string $message): void;
}
