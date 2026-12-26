<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Models\ApiToken;
use App\Support\RowSecurity;
use Laravel\Sanctum\Events\TokenAuthenticated;

/**
 * Replaces Sanctum's own last-used write, which saves on every request and so
 * adds an audit row per call. This writes at most once per interval, quietly.
 * No organization is bound when the event fires, so the write bypasses row
 * security.
 *
 * Listeners in this directory are discovered by their `handle()` signature.
 */
final readonly class RecordApiTokenUse
{
    public function handle(TokenAuthenticated $event): void
    {
        $token = $event->token;
        $interval = config()->integer('api.last_used_interval_seconds');

        if (! $token instanceof ApiToken) {
            return;
        }

        if ($token->last_used_at !== null && $token->last_used_at->gt(now()->subSeconds($interval))) {
            return;
        }

        RowSecurity::bypass(function () use ($token): void {
            $token->forceFill(['last_used_at' => now()])->saveQuietly();
        });
    }
}
