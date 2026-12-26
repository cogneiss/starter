<?php

declare(strict_types=1);

namespace App\Support\Analytics;

use App\Enums\CookieConsentChoice;
use Illuminate\Support\Facades\Context;

/**
 * The one place Do Not Track and cookie consent are consulted server-side.
 * Every reporter dispatches through these methods, so DNT: 1 means nothing is
 * sent no matter which driver is bound, and a browser request sends nothing
 * until the visitor has granted consent.
 *
 * Queued work keeps the answer of the browser request that started it, through
 * Laravel Context (set in `HonorDoNotTrack`), so a denied visitor's import job
 * sends nothing either. A call with no session and no such answer (an API
 * token, the console, the scheduler) is sent: those events carry a model name
 * and ids only and touch no browser.
 *
 * Known limit: the Stripe webhook runs in the `web` group and so has a session,
 * which means its events are suppressed. Upgrade path: give that route its own
 * group without a session.
 */
trait DispatchesAnalytics
{
    /**
     * @param  array<string, mixed>  $traits
     */
    abstract protected function sendIdentify(string $userId, array $traits): void;

    /**
     * @param  array<string, mixed>  $traits
     */
    abstract protected function sendGroup(string $groupId, array $traits): void;

    /**
     * @param  array<string, mixed>  $properties
     */
    abstract protected function sendTrack(string $event, array $properties): void;

    /**
     * @param  array<string, mixed>  $traits
     */
    public function identify(string $userId, array $traits = []): void
    {
        if ($this->suppressed()) {
            return;
        }

        $this->sendIdentify($userId, $traits);
    }

    /**
     * @param  array<string, mixed>  $traits
     */
    public function group(string $groupId, array $traits = []): void
    {
        if ($this->suppressed()) {
            return;
        }

        $this->sendGroup($groupId, $traits);
    }

    /**
     * @param  array<string, mixed>  $properties
     */
    public function track(string $event, array $properties = []): void
    {
        if ($this->suppressed()) {
            return;
        }

        $this->sendTrack($event, $properties);
    }

    private function suppressed(): bool
    {
        $request = request();

        if ($request->header('DNT') === '1') {
            return true;
        }

        if (! $request->hasSession()) {
            return Context::getHidden(CookieConsent::CONTEXT_KEY) === false;
        }

        return CookieConsent::choice($request) !== CookieConsentChoice::Granted;
    }
}
