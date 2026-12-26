<?php

declare(strict_types=1);

namespace App\Support\Analytics;

use App\Enums\CookieConsentChoice;

/**
 * The one place Do Not Track and cookie consent are consulted server-side.
 * Every reporter dispatches through these methods, so DNT: 1 means nothing is
 * sent no matter which driver is bound, and a browser request sends nothing
 * until the visitor has granted consent.
 *
 * A call with no session (an API token, the console, a queue worker) is sent:
 * those events carry a model name and ids only and touch no browser.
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
            return false;
        }

        return CookieConsent::choice($request) !== CookieConsentChoice::Granted;
    }
}
