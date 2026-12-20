<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\WaitlistEntry;
use Illuminate\Support\Str;

/**
 * Put an address on the waitlist. An address already on it, in any state, is
 * left alone, so the caller can answer the same way every time.
 */
final readonly class JoinWaitlist
{
    public function handle(string $email, ?string $name): void
    {
        WaitlistEntry::query()->firstOrCreate(
            ['email' => Str::lower($email)],
            ['name' => $name],
        );
    }
}
