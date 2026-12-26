<?php

declare(strict_types=1);

namespace App\Support\Sms;

use App\Contracts\SmsSender;
use Illuminate\Support\Facades\Log;

/**
 * Writes the message to the log instead of sending it. Logging the code is the
 * whole purpose of this driver, as `MAIL_MAILER=log` is for mail. No real
 * person can receive a code through it, so it is unavailable in production.
 */
final readonly class LogSmsSender implements SmsSender
{
    public function isAvailable(): bool
    {
        return ! app()->isProduction();
    }

    public function send(string $to, string $message): void
    {
        Log::info('SMS not sent, the log driver is active.', ['to' => $to, 'message' => $message]);
    }
}
