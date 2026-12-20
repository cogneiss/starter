<?php

declare(strict_types=1);

use App\Jobs\SendWebhookDelivery;
use App\Models\Organization;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use App\Webhooks\Signature;
use Illuminate\Support\Facades\Http;

const DOCUMENTED_SECRET = 'whsec_ZG9jdW1lbnRlZC1zZWNyZXQtYnl0ZXM=';

/**
 * The verification snippet published in SECURITY.md is executed here against
 * a real delivery: what the documentation tells receivers to run must accept
 * what the application actually sends, refuse a tampered body, and refuse a
 * replayed timestamp.
 */
beforeEach(function (): void {
    $this->organization = Organization::factory()->create();

    fakeWebhookDns();
});

/**
 * Extracts and loads the exact ```php block from SECURITY.md, so these tests
 * exercise the published code, not a re-implementation of it.
 */
function documentedWebhookVerifier(): void
{
    if (function_exists('verifyWebhook')) {
        return;
    }

    preg_match('/```php\n(.*?)```/s', (string) file_get_contents(base_path('SECURITY.md')), $matches);

    expect($matches[1] ?? '')->toContain('function verifyWebhook');

    eval($matches[1]);
}

function captureWebhookRequest(Organization $organization): array
{
    $endpoint = WebhookEndpoint::factory()->create([
        'organization_id' => $organization->id,
        'url' => 'https://hooks.example.com/in',
        'secret' => DOCUMENTED_SECRET,
    ]);

    $delivery = WebhookDelivery::factory()->create([
        'organization_id' => $organization->id,
        'webhook_endpoint_id' => $endpoint->id,
    ]);

    $captured = [];

    Http::fake(function ($request) use (&$captured) {
        $captured = [
            'body' => $request->body(),
            'id' => $request->header('webhook-id')[0],
            'signature' => $request->header('webhook-signature')[0],
            'timestamp' => (int) $request->header('webhook-timestamp')[0],
        ];

        return Http::response('ok');
    });

    dispatch(new SendWebhookDelivery($delivery->id, $organization->id));

    expect($captured)->not->toBe([]);

    return $captured;
}

it('documented snippet verifies a real delivery', function (): void {
    documentedWebhookVerifier();

    $captured = captureWebhookRequest($this->organization);

    expect(verifyWebhook(
        $captured['id'],
        $captured['timestamp'],
        $captured['body'],
        $captured['signature'],
        DOCUMENTED_SECRET,
    ))->toBeTrue();
});

it('documented snippet fails when one byte of the body changes', function (): void {
    documentedWebhookVerifier();

    $captured = captureWebhookRequest($this->organization);

    $tampered = $captured['body'];
    $tampered[0] = $tampered[0] === '{' ? '[' : '{';

    expect(verifyWebhook($captured['id'], $captured['timestamp'], $tampered, $captured['signature'], DOCUMENTED_SECRET))->toBeFalse()
        ->and(verifyWebhook($captured['id'], $captured['timestamp'], $captured['body'], $captured['signature'], 'whsec_'.base64_encode('wrong-secret-bytes')))->toBeFalse();
});

it('documented snippet rejects a stale timestamp even with a genuine signature', function (): void {
    documentedWebhookVerifier();

    $body = '{"event":"users.created"}';
    $secret = DOCUMENTED_SECRET;
    $stale = time() - 301;

    expect(verifyWebhook('msg_a', $stale, $body, Signature::sign('msg_a', $stale, $body, $secret), $secret))->toBeFalse()
        ->and(verifyWebhook('msg_a', time(), $body, Signature::sign('msg_a', time(), $body, $secret), $secret))->toBeTrue();
});

it('verify accepts a fresh signature and refuses tampering and replays', function (): void {
    $body = '{"event":"users.updated"}';
    $secret = 'whsec_'.base64_encode('unit-secret-bytes');
    $now = time();

    $signature = Signature::sign('msg_1', $now, $body, $secret);

    expect(Signature::verify('msg_1', $now, $body, $signature, $secret))->toBeTrue()
        ->and(Signature::verify('msg_1', $now, $body.' ', $signature, $secret))->toBeFalse()
        ->and(Signature::verify('msg_2', $now, $body, $signature, $secret))->toBeFalse()
        ->and(Signature::verify('msg_1', $now, $body, $signature, $secret, tolerance: 5))->toBeTrue()
        ->and(Signature::verify('msg_1', $now - 6, $body, Signature::sign('msg_1', $now - 6, $body, $secret), $secret, tolerance: 5))->toBeFalse();

    $stale = $now - 301;

    expect(Signature::verify('msg_1', $stale, $body, Signature::sign('msg_1', $stale, $body, $secret), $secret))->toBeFalse();
});
