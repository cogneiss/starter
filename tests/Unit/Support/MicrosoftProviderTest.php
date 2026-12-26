<?php

declare(strict_types=1);

use App\Support\Socialite\MicrosoftProvider;
use GuzzleHttp\Client;
use GuzzleHttp\Psr7\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Laravel\Socialite\Contracts\User;
use Laravel\Socialite\Two\InvalidStateException;
use SocialiteProviders\Manager\Config;
use Tests\Support\MicrosoftFake;

const MS_TID = MicrosoftFake::TID;
const MS_OID = MicrosoftFake::OID;
const MS_CLIENT = MicrosoftFake::CLIENT;

/**
 * Runs the whole callback against a mocked Microsoft. The provider owns its
 * Guzzle client, so Http::fake() does not reach it and the client is injected.
 *
 * @param  array<string, mixed>  $claims
 * @param  array<string, string>  $graph
 */
function msUser(array $claims = [], ?array $signer = null, ?array $published = null, string $tenant = 'organizations', array $graph = []): User
{
    Cache::flush();

    $provider = new MicrosoftProvider(Request::create('/auth/microsoft/callback', 'GET', ['code' => 'abc']), MS_CLIENT, 'secret', 'https://app.test/auth/microsoft/callback');
    $provider->setConfig(new Config(MS_CLIENT, 'secret', 'https://app.test/auth/microsoft/callback', [
        'tenant' => $tenant,
        'validate_id_token' => true,
    ]));
    $provider->setHttpClient(new Client(['handler' => MicrosoftFake::stack($claims, $signer, $published, $graph)]));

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
    $attacker = MicrosoftFake::keyPair('key-1');

    msUser(signer: $attacker, published: MicrosoftFake::keyPair('key-1'));
})->throws(InvalidStateException::class, 'Error on validating id_token');

it('refuses a token signed with a key Microsoft does not publish', function (): void {
    msUser(signer: MicrosoftFake::keyPair('rogue'), published: MicrosoftFake::keyPair('key-1'));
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

it('accepts the common tenant', function (): void {
    expect(msUser(tenant: 'common')->getId())->toBe(MS_TID.':'.MS_OID);
});

it('refuses another tenant when one is configured', function (): void {
    msUser(tenant: '99999999-9999-4999-8999-999999999999');
})->throws(InvalidStateException::class, 'another tenant');

it('refuses a tenant that is not an id, organizations or common', function (string $tenant): void {
    msUser(tenant: $tenant);
})->throws(InvalidStateException::class, 'MICROSOFT_TENANT must be')->with(['contoso.onmicrosoft.com', 'consumers']);

it('refuses a token that carries no claims', function (): void {
    Cache::flush();

    $provider = new MicrosoftProvider(Request::create('/', 'GET', ['code' => 'abc']), MS_CLIENT, 'secret', 'https://app.test/callback');
    $provider->setConfig(new Config(MS_CLIENT, 'secret', 'https://app.test/callback', ['tenant' => 'organizations', 'validate_id_token' => true]));
    $provider->setHttpClient(new Client(['handler' => MicrosoftFake::wrap(fn (): Response => new Response(200, [], json_encode(['access_token' => 'access', 'id' => 'x'])))]));

    $provider->stateless()->user();
})->throws(InvalidStateException::class, 'claims are unavailable');
