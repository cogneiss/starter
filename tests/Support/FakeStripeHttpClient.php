<?php

declare(strict_types=1);

namespace Tests\Support;

use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;

/**
 * Stands in for stripe-php's HTTP client so the Cashier adapter is exercised
 * end to end with canned Stripe JSON and no network. It records each request.
 */
final class FakeStripeHttpClient implements ClientInterface
{
    /** @var list<array{0: string, 1: string, 2: mixed, 3: list<string>}> method, path, params and the raw request headers */
    public array $requests = [];

    /** @var list<string> the meter event identifiers already accepted, as Stripe's 24 hour dedupe keeps them */
    public array $meterIdentifiers = [];

    /** Answer the next meter events with this 400 error code instead of accepting them. */
    public ?string $meterError = null;

    /** @var array<string, array{0: int, 1: array<string, mixed>}> "method path" => status and body, answered before the defaults */
    public array $responses = [];

    public static function install(): self
    {
        $client = new self();

        ApiRequestor::setHttpClient($client);

        return $client;
    }

    public static function uninstall(): void
    {
        ApiRequestor::setHttpClient(null);
    }

    public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null)
    {
        $path = (string) parse_url((string) $absUrl, PHP_URL_PATH);

        $this->requests[] = [(string) $method, $path, $params, array_values(array_filter((array) $headers, is_string(...)))];

        if ($path === '/v2/billing/meter_events' && ($error = $this->meterRejection($params)) !== null) {
            return [json_encode(['error' => ['type' => 'invalid_request_error', 'code' => $error, 'message' => 'Rejected by the fake.']], JSON_THROW_ON_ERROR), 400, []];
        }

        $canned = $this->responses[mb_strtolower((string) $method).' '.$path] ?? null;

        if ($canned !== null) {
            return [json_encode($canned[1], JSON_THROW_ON_ERROR), $canned[0], []];
        }

        $body = match (true) {
            $path === '/v1/customers' => ['id' => 'cus_fake', 'object' => 'customer'],
            $path === '/v1/checkout/sessions' => ['id' => 'cs_fake', 'object' => 'checkout.session', 'url' => 'https://checkout.stripe.test/c/pay'],
            $path === '/v1/invoices' => ['id' => 'in_fake', 'object' => 'invoice', 'status' => 'draft'],
            str_starts_with($path, '/v1/invoices/') => ['id' => explode('/', $path)[3], 'object' => 'invoice', 'status' => 'open'],
            $path === '/v1/invoiceitems' && $method === 'get' => ['object' => 'list', 'data' => [], 'has_more' => false],
            $path === '/v1/invoiceitems' => ['id' => 'ii_fake', 'object' => 'invoiceitem'],
            $path === '/v1/billing_portal/sessions' => ['id' => 'bps_fake', 'object' => 'billing_portal.session', 'url' => 'https://billing.stripe.test/p/session'],
            str_starts_with($path, '/v1/subscriptions/') => $this->subscription($path, $params),
            $path === '/v2/billing/meter_events' => $this->meterEvent($params),
            str_starts_with($path, '/v1/subscription_items/') => [
                'id' => basename($path),
                'object' => 'subscription_item',
                'quantity' => is_array($params) ? ($params['quantity'] ?? 1) : 1,
                'current_period_end' => time() + 86400 * 30,
                'price' => ['id' => 'price_pro', 'product' => 'prod_pro'],
            ],
            default => ['id' => 'obj_fake', 'object' => 'unknown'],
        };

        return [json_encode($body, JSON_THROW_ON_ERROR), 200, []];
    }

    /**
     * @return list<string>
     */
    public function paths(): array
    {
        return array_map(fn (array $request): string => $request[0].' '.$request[1], $this->requests);
    }

    /**
     * The 400 code for a rejected meter event: a forced error, or the repeat of an identifier.
     */
    private function meterRejection(mixed $params): ?string
    {
        if ($this->meterError !== null) {
            return $this->meterError;
        }

        $identifier = is_array($params) && is_string($params['identifier'] ?? null) ? $params['identifier'] : null;

        if ($identifier !== null && in_array($identifier, $this->meterIdentifiers, true)) {
            return 'duplicate_meter_event';
        }

        if ($identifier !== null) {
            $this->meterIdentifiers[] = $identifier;
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    private function meterEvent(mixed $params): array
    {
        $params = is_array($params) ? $params : [];

        return [
            'object' => 'v2.billing.meter_event',
            'event_name' => $params['event_name'] ?? null,
            'identifier' => $params['identifier'] ?? null,
            'timestamp' => $params['timestamp'] ?? null,
            'livemode' => false,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function subscription(string $path, mixed $params): array
    {
        $params = is_array($params) ? $params : [];
        $deleted = (array_last($this->requests)[0] ?? '') === 'delete';

        return [
            'id' => basename($path),
            'object' => 'subscription',
            'status' => $deleted ? 'canceled' : 'active',
            'quantity' => $params['quantity'] ?? 1,
            'cancel_at_period_end' => $params['cancel_at_period_end'] ?? false,
            'current_period_end' => time() + 86400 * 30,
            'items' => ['data' => [[
                'id' => 'si_fake',
                'quantity' => $params['quantity'] ?? 1,
                'current_period_end' => time() + 86400 * 30,
                'price' => ['id' => 'price_pro', 'product' => 'prod_pro'],
            ]]],
        ];
    }
}
