<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The Stripe webhook exists only while a signing secret is set. Cashier checks
 * a signature only when the secret is set, so an unsigned endpoint must never
 * be reachable: without the secret the route answers 404 like any unknown URL.
 */
final class EnsureStripeWebhookConfigured
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(filled(config('cashier.webhook.secret')) && filled(config('cashier.secret')), 404);

        return $next($request);
    }
}
