<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Enums\CookieConsentChoice;
use App\Support\Analytics\CookieConsent;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Shares the browser's Do Not Track preference with the front end so any
 * analytics added later can honour it. This application ships the signal, not
 * the analytics. It also records, in Laravel Context, whether this browser
 * request may send analytics, so a job the request queues keeps the answer.
 */
final readonly class HonorDoNotTrack
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        Inertia::share('doNotTrack', $request->header('DNT') === '1');

        Context::addHidden(
            CookieConsent::CONTEXT_KEY,
            $request->header('DNT') !== '1' && CookieConsent::choice($request) === CookieConsentChoice::Granted,
        );

        return $next($request);
    }

    /**
     * Forgets the answer once the response is sent, so it cannot leak into the
     * next request a long-lived worker handles.
     */
    public function terminate(): void
    {
        Context::forgetHidden(CookieConsent::CONTEXT_KEY);
    }
}
