<?php

declare(strict_types=1);

namespace Tests\Support;

use Closure;
use Firebase\JWT\JWT;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Message\RequestInterface;

/**
 * A Microsoft that answers offline: token endpoint, Graph, discovery document
 * and key set, with an ID token signed by a throwaway RSA key. The driver owns
 * its Guzzle client, so Http::fake() does not reach it; the handler stack is
 * passed in through the `guzzle` key of `services.microsoft`, or set on a
 * provider built by hand.
 */
final class MicrosoftFake
{
    public const string TID = '11111111-1111-4111-8111-111111111111';

    public const string OID = '22222222-2222-4222-8222-222222222222';

    public const string CLIENT = 'client-id';

    /**
     * The private key signs, the public half is served as the JWKS.
     *
     * @return array{private: string, jwk: array<string, string>}
     */
    public static function keyPair(string $kid = 'key-1'): array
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
     * A claim set given as null is left out of the token.
     *
     * @param  array<string, mixed>  $claims
     * @return array<string, mixed>
     */
    public static function claims(array $claims = []): array
    {
        return array_filter([
            'iss' => 'https://login.microsoftonline.com/'.self::TID.'/v2.0',
            'aud' => self::CLIENT,
            'exp' => time() + 3600,
            'tid' => self::TID,
            'oid' => self::OID,
            'name' => 'Mallory Attacker',
            'email' => 'mallory@evil.test',
            'xms_edov' => true,
            ...$claims,
        ], fn (mixed $value): bool => $value !== null);
    }

    /**
     * @param  array<string, mixed>  $claims
     * @param  array{private: string, jwk: array<string, string>}|null  $signer  signs the token, a fresh key by default
     * @param  array{private: string, jwk: array<string, string>}|null  $published  the key Microsoft serves, the signer's by default
     * @param  array<string, string>  $graph
     */
    public static function stack(array $claims = [], ?array $signer = null, ?array $published = null, array $graph = []): HandlerStack
    {
        $signer ??= self::keyPair();
        $published ??= $signer;
        $idToken = JWT::encode(self::claims($claims), $signer['private'], 'RS256', $signer['jwk']['kid']);

        return self::wrap(fn (RequestInterface $request): Response => self::respond($request, $idToken, $published, $graph));
    }

    /**
     * @param  Closure(RequestInterface): Response  $respond
     */
    public static function wrap(Closure $respond): HandlerStack
    {
        $stack = new HandlerStack(fn (RequestInterface $request): PromiseInterface => Create::promiseFor($respond($request)));
        $stack->push(Middleware::httpErrors(), 'http_errors');

        return $stack;
    }

    /**
     * @param  array{private: string, jwk: array<string, string>}  $published
     * @param  array<string, string>  $graph
     */
    private static function respond(RequestInterface $request, string $idToken, array $published, array $graph): Response
    {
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
    }
}
