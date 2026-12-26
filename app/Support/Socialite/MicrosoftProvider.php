<?php

declare(strict_types=1);

namespace App\Support\Socialite;

use Illuminate\Support\Str;
use Laravel\Socialite\Two\InvalidStateException;
use SocialiteProviders\Manager\OAuth2\User;
use SocialiteProviders\Microsoft\Provider;
use stdClass;

/**
 * Microsoft (Entra ID) sign-in that identifies a person by the signed ID token.
 *
 * The stock driver returns the user principal name as the email and the Graph
 * response as the raw payload, and neither is evidence of anything: a tenant
 * administrator chooses both. The identity here is `tid:oid` from the validated
 * ID token, the address is the token's `email` claim, and `xms_edov` travels in
 * the raw payload so `LinkSocialAccount` can decide whether that address counts.
 */
final class MicrosoftProvider extends Provider
{
    /**
     * `email` is the claim this class reads; the stock `User.Read` serves the Graph call it makes.
     *
     * @var array<mixed>
     */
    protected $scopes = ['openid', 'profile', 'email', 'User.Read'];

    /**
     * @param  array<mixed>  $user  the Graph response, kept in the raw payload only
     *
     * @throws InvalidStateException
     */
    protected function mapUserToObject(array $user): User
    {
        $claims = $this->getClaims();

        throw_unless($claims instanceof stdClass, InvalidStateException::class, 'The ID token claims are unavailable.');

        $tid = $this->claim($claims, 'tid');
        $oid = $this->claim($claims, 'oid');

        throw_if($tid === '' || $oid === '', InvalidStateException::class, 'The ID token has no tenant or object id.');

        $tenant = $this->getConfig('tenant', 'organizations');

        throw_unless(is_string($tenant) && (Str::isUuid($tenant) || in_array($tenant, ['organizations', 'common'], true)), InvalidStateException::class, 'MICROSOFT_TENANT must be a tenant id, organizations or common.');

        throw_if(Str::isUuid($tenant) && strcasecmp($tenant, $tid) !== 0, InvalidStateException::class, 'The ID token is from another tenant.');

        $name = $this->claim($claims, 'name');

        return (new User)
            ->setRaw([...$user, 'tid' => $tid, 'oid' => $oid, 'xms_edov' => $claims->xms_edov ?? null])
            ->map([
                'id' => $tid.':'.$oid,
                'nickname' => null,
                'name' => $name !== '' ? $name : null,
                'email' => $this->claim($claims, 'email'),
                'avatar' => null,
            ]);
    }

    private function claim(stdClass $claims, string $name): string
    {
        $value = $claims->{$name} ?? '';

        return is_string($value) ? $value : '';
    }
}
