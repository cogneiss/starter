<?php

declare(strict_types=1);

use App\Support\Socialite\MicrosoftProvider;
use Firebase\JWT\JWT;
use GuzzleHttp\Client;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Laravel\Socialite\Contracts\User;
use Laravel\Socialite\Two\InvalidStateException;
use Psr\Http\Message\RequestInterface;
use SocialiteProviders\Manager\Config;

const MS_TID = '11111111-1111-4111-8111-111111111111';
const MS_OID = '22222222-2222-4222-8222-222222222222';
const MS_CLIENT = 'client-id';

/**
 * A throwaway RSA key pair: the private key signs, the public half is served as a JWKS.
 *
 * @return array{private: string, jwk: array<string, string>}
 */
function msKeyPair(string $kid = 'key-1'): array
{
    $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    openssl_pkey_export($key, $private);
    $rsa = openssl_pkey_get_details($key)['rsa'];
    $encode = fn (string $bytes): string => mb_rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');

    return [
        'private' => $private,
        'jwk' => ['kty' => 'RSA', 'use' => 'sig', 'alg' => 'RS256', 'kid' => $kid, 'n' => $encode($rsa['n']), 'e' => $encode($rsa['e'])],
    ];
}

/**
 * @param  array<string, mixed>  $claims
 * @return array<string, mixed>
 */
function msClaims(array $claims = []): array
{
    return array_filter([
        'iss' => 'https://login.microsoftonline.com/'.MS_TID.'/v2.0',
        'aud' => MS_CLIENT,
        'exp' => time() + 3600,
        'tid' => MS_TID,
        'oid' => MS_OID,
        'name' => 'Mallory Attacker',
        'email' => 'mallory@evil.test',
        'xms_edov' => true,
        ...$claims,
    ], fn (mixed $value): bool => $value !== null);
}

/**
 * Runs the whole callback against a mocked Microsoft: token endpoint, Graph,
 * discovery document and key set. The provider owns its Guzzle client, so
 * Http::fake() does not reach it and the client is injected.
 *
 * @param  array<string, mixed>  $claims
 * @param  array<string, string>  $graph
 */
function msUser(array $claims = [], ?array $signer = null, ?array $published = null, string $tenant = 'organizations', array $graph = []): User
{
    Cache::flush();

    $signer ??= msKeyPair();
    $published ??= $signer;
    $idToken = JWT::encode(msClaims($claims), $signer['private'], 'RS256', $signer['jwk']['kid']);

    $handler = function (RequestInterface $request) use ($idToken, $published, $graph): Response {
        $url = (string) $request->getUri();

        return match (true) {
            str_contains($url, '/oauth2/v2.0/token') => new Response(200, [], json_encode(['access_token' => 'access', 'id_token' => $idToken])),
            str_contains($url, 'graph.microsoft.com') => new Response(200, [], json_encode([
                'id' => 'graph-object-id',
                'displayName' => 'Graph Name',
                'userPrincipalName' => 'victim@corp.test',
                'mail' => 'victim@corp.test',
                ...$graph,
            ])),
            str_contains($url, '.well-known/openid-configuration') => new Response(200, [], json_encode([
                'issuer' => 'https://login.microsoftonline.com/{tenantid}/v2.0',
                'jwks_uri' => 'https://login.microsoftonline.com/common/discovery/v2.0/keys',
                'id_token_signing_alg_values_supported' => ['RS256'],
            ])),
            str_contains($url, '/discovery/v2.0/keys') => new Response(200, [], json_encode(['keys' => [$published['jwk']]])),
            default => new Response(404),
        };
    };

    $provider = new MicrosoftProvider(Request::create('/auth/microsoft/callback', 'GET', ['code' => 'abc']), MS_CLIENT, 'secret', 'https://app.test/auth/microsoft/callback');
    $provider->setConfig(new Config(MS_CLIENT, 'secret', 'https://app.test/auth/microsoft/callback', [
        'tenant' => $tenant,
        'validate_id_token' => true,
    ]));
    $provider->setHttpClient(msClient($handler));

    return $provider->stateless()->user();
}

it('keys the identity on tenant and object id and takes the email from the token', function (): void {
    $user = msUser();

    expect($user->getId())->toBe(MS_TID.':'.MS_OID)
        ->and($user->getEmail())->toBe('mallory@evil.test')
        ->and($user->getName())->toBe('Mallory Attacker')
        ->and($user->getRaw())->toMatchArray(['tid' => MS_TID, 'oid' => MS_OID, 'xms_edov' => true]);
});

it('requests the email scope', function (): void {
    $provider = new MicrosoftProvider(Request::create('/'), MS_CLIENT, 'secret', 'https://app.test/callback');

    expect($provider->getScopes())->toBe(['openid', 'profile', 'email', 'User.Read']);
});

it('never uses the user principal name or the Graph mail as the address', function (): void {
    $user = msUser(['email' => null]);

    expect($user->getEmail())->toBe('')
        ->and($user->getEmail())->not->toBe('victim@corp.test')
        ->and($user->getRaw()['mail'])->toBe('victim@corp.test');
});

it('carries an absent xms_edov as null', function (): void {
    expect(msUser(['xms_edov' => null])->getRaw()['xms_edov'])->toBeNull();
});

it('names nobody when the token carries no name', function (): void {
    expect(msUser(['name' => null])->getName())->toBeNull();
});

it('treats the same object id under another tenant as a different identity', function (): void {
    $other = msUser(['tid' => '33333333-3333-4333-8333-333333333333', 'iss' => 'https://login.microsoftonline.com/33333333-3333-4333-8333-333333333333/v2.0']);

    expect($other->getId())->toBe('33333333-3333-4333-8333-333333333333:'.MS_OID)
        ->and($other->getId())->not->toBe(msUser()->getId());
});

it('refuses a token with no object id', function (): void {
    msUser(['oid' => null]);
})->throws(InvalidStateException::class, 'no tenant or object id');

it('refuses a token whose object id is not a string', function (): void {
    msUser(['oid' => 42]);
})->throws(InvalidStateException::class, 'no tenant or object id');

it('refuses a token signed with another key', function (): void {
    $attacker = msKeyPair('key-1');

    msUser(signer: $attacker, published: msKeyPair('key-1'));
})->throws(InvalidStateException::class, 'Error on validating id_token');

it('refuses a token signed with a key Microsoft does not publish', function (): void {
    msUser(signer: msKeyPair('rogue'), published: msKeyPair('key-1'));
})->throws(InvalidStateException::class);

it('refuses a token minted for another application', function (): void {
    msUser(['aud' => 'someone-elses-client']);
})->throws(InvalidStateException::class, 'aud on id_token');

it('refuses an expired token', function (): void {
    msUser(['exp' => time() - 10]);
})->throws(InvalidStateException::class);

it('refuses a token from another issuer', function (): void {
    msUser(['iss' => 'https://evil.test/'.MS_TID.'/v2.0']);
})->throws(InvalidStateException::class, 'iss on id_token');

it('accepts the configured tenant', function (): void {
    expect(msUser(tenant: MS_TID)->getId())->toBe(MS_TID.':'.MS_OID);
});

it('refuses another tenant when one is configured', function (): void {
    msUser(tenant: '99999999-9999-4999-8999-999999999999');
})->throws(InvalidStateException::class, 'another tenant');

it('refuses a token that carries no claims', function (): void {
    Cache::flush();

    $handler = fn (): Response => new Response(200, [], json_encode(['access_token' => 'access', 'id' => 'x']));
    $provider = new MicrosoftProvider(Request::create('/', 'GET', ['code' => 'abc']), MS_CLIENT, 'secret', 'https://app.test/callback');
    $provider->setConfig(new Config(MS_CLIENT, 'secret', 'https://app.test/callback', ['tenant' => 'organizations', 'validate_id_token' => true]));
    $provider->setHttpClient(msClient($handler));

    $provider->stateless()->user();
})->throws(InvalidStateException::class, 'claims are unavailable');

/**
 * @param  Closure(RequestInterface): Response  $respond
 */
function msClient(Closure $respond): Client
{
    $stack = new HandlerStack(fn (RequestInterface $request): PromiseInterface => Create::promiseFor($respond($request)));
    $stack->push(Middleware::httpErrors(), 'http_errors');

    return new Client(['handler' => $stack]);
}
