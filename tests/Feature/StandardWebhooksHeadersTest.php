<?php

declare(strict_types=1);

use App\Actions\CreateWebhookEndpoint;
use App\Jobs\SendWebhookDelivery;
use App\Models\Organization;
use App\Models\User;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use App\Support\OrganizationContext;
use App\Webhooks\Signature;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

/**
 * The delivery follows the Standard Webhooks scheme: webhook-id,
 * webhook-timestamp and webhook-signature, and no legacy X- headers.
 */
beforeEach(function (): void {
    $this->organization = Organization::factory()->create();

    fakeWebhookDns();
});

/**
 * @return array{headers: array<string, array<int, string>>, body: string}
 */
function sendStandardWebhook(Organization $organization, WebhookDelivery $delivery): array
{
    $captured = [];

    Http::fake(function ($request) use (&$captured) {
        $captured = ['headers' => $request->headers(), 'body' => $request->body()];

        return Http::response('ok');
    });

    dispatch(new SendWebhookDelivery($delivery->id, $organization->id));

    return $captured;
}

it('matches the published Standard Webhooks test vector', function (): void {
    $signature = Signature::sign(
        'msg_p5jXN8AQM9LWM0D4loKWxJek',
        1614265330,
        '{"test": 2432232314}',
        'whsec_MfKQ9r8GKYqrTwjUPD8ILPZIo2LaLaSw',
    );

    expect($signature)->toBe('v1,g0hM9SsE+OTPJTGt/tmIKtSyZlE3uFJELVlNIOLJ1OE=');
});

it('matches an independently computed signature and treats an unprefixed secret as raw bytes', function (): void {
    $expected = 'v1,'.base64_encode(hash_hmac('sha256', 'msg_1.100.body', 'raw-secret', true));
    $prefixed = 'v1,'.base64_encode(hash_hmac('sha256', 'msg_1.100.body', 'key-bytes', true));

    expect(Signature::sign('msg_1', 100, 'body', 'raw-secret'))->toBe($expected)
        ->and(Signature::sign('msg_1', 100, 'body', 'whsec_'.base64_encode('key-bytes')))->toBe($prefixed)
        ->and(Signature::sign('msg_1', 100, 'body', 'whsec_not base64!'))
        ->toBe('v1,'.base64_encode(hash_hmac('sha256', 'msg_1.100.body', 'whsec_not base64!', true)));
});

it('verifies against any entry in a space-separated signature list', function (): void {
    $secret = 'whsec_'.base64_encode(random_bytes(32));
    $now = time();
    $good = Signature::sign('msg_1', $now, 'body', $secret);

    expect(Signature::verify('msg_1', $now, 'body', 'v1,AAAA '.$good, $secret))->toBeTrue()
        ->and(Signature::verify('msg_1', $now, 'body', $good.' v1,AAAA', $secret))->toBeTrue()
        ->and(Signature::verify('msg_1', $now, 'body', 'v1,AAAA v1,BBBB', $secret))->toBeFalse()
        ->and(Signature::verify('msg_1', $now, 'body', '', $secret))->toBeFalse();
});

it('sends the three Standard Webhooks headers and no legacy ones', function (): void {
    $endpoint = WebhookEndpoint::factory()->create([
        'organization_id' => $this->organization->id,
        'url' => 'https://hooks.example.com/in',
        'secret' => 'whsec_'.base64_encode(random_bytes(32)),
    ]);
    $delivery = WebhookDelivery::factory()->create([
        'organization_id' => $this->organization->id,
        'webhook_endpoint_id' => $endpoint->id,
    ]);

    $sent = sendStandardWebhook($this->organization, $delivery);

    expect($sent['headers'])->not->toHaveKeys(['X-Signature', 'X-Timestamp'])
        ->and($sent['headers']['webhook-id'][0])->toBe('msg_'.$delivery->id)
        ->and((int) $sent['headers']['webhook-timestamp'][0])->toBeGreaterThan(time() - 5)
        ->and(Signature::verify(
            $sent['headers']['webhook-id'][0],
            (int) $sent['headers']['webhook-timestamp'][0],
            $sent['body'],
            $sent['headers']['webhook-signature'][0],
            $endpoint->secret,
        ))->toBeTrue();
});

it('keeps the webhook id stable across retries and takes it from the delivery, not the payload', function (): void {
    $endpoint = WebhookEndpoint::factory()->create([
        'organization_id' => $this->organization->id,
        'url' => 'https://hooks.example.com/in',
    ]);
    $delivery = WebhookDelivery::factory()->create([
        'organization_id' => $this->organization->id,
        'webhook_endpoint_id' => $endpoint->id,
        'payload' => ['id' => 'msg_spoofed', 'timestamp' => 1],
    ]);

    $first = sendStandardWebhook($this->organization, $delivery);
    $delivery->update(['status' => 'failed']);
    $second = sendStandardWebhook($this->organization, $delivery->refresh());

    expect($first['headers']['webhook-id'][0])->toBe('msg_'.$delivery->id)
        ->and($second['headers']['webhook-id'][0])->toBe($first['headers']['webhook-id'][0])
        ->and((int) $first['headers']['webhook-timestamp'][0])->not->toBe(1);
});

it('mints new secrets as whsec_ plus 32 base64-encoded random bytes', function (): void {
    Queue::fake();
    $user = User::factory()->create();

    $created = resolve(OrganizationContext::class)->runAs(
        $this->organization,
        fn (): array => resolve(CreateWebhookEndpoint::class)->handle($user, 'https://hooks.example.com/in', null, []),
    );
    $secret = $created['secret'];

    expect($secret)->toStartWith('whsec_')
        ->and(mb_strlen(bin2hex((string) base64_decode(mb_substr($secret, 6), true))))->toBe(64);
});
