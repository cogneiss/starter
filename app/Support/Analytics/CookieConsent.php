<?php

declare(strict_types=1);

namespace App\Support\Analytics;

use App\Enums\CookieConsentChoice;
use Illuminate\Http\Request;

/**
 * The only reader of the `cookie_consent` cookie. The browser writes it, so
 * it is left unencrypted beside `appearance` and `sidebar_state`, and a value
 * that is missing or unknown counts as no answer.
 */
final class CookieConsent
{
    public const string COOKIE = 'cookie_consent';

    /**
     * The Context key that carries a browser request's answer into the jobs it
     * queues: `true` when events may be sent, `false` when they may not. Work
     * with no originating browser request never sets it.
     */
    public const string CONTEXT_KEY = 'analytics.allowed';

    public static function choice(Request $request): ?CookieConsentChoice
    {
        $value = $request->cookie(self::COOKIE);

        return is_string($value) ? CookieConsentChoice::tryFrom($value) : null;
    }

    /**
     * Whether the person has to be asked at all. Only PostHog sends anything
     * about a browser visit today, so a missing key or Do Not Track means no
     * banner. A developer who adds a browser analytics provider without
     * PostHog must make this true for it too, or the browser gate in
     * `resources/js/lib/analytics.ts` stays closed.
     */
    public static function required(Request $request): bool
    {
        return filled(config('services.posthog.key')) && $request->header('DNT') !== '1';
    }
}
