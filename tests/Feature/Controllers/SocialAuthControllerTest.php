<?php

declare(strict_types=1);

use App\Models\SocialAccount;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Testing\TestResponse;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Laravel\Socialite\Two\User as SocialiteUser;
use Tests\Support\MicrosoftFake;
use Tests\TestCase;

beforeEach(function (): void {
    config()->set('features.defaults.social-login-enabled', true);
    config()->set('services.github.client_id', 'client-id');
});

function socialiteIdentity(string $id = 'provider-1', string $email = 'ada@example.com'): SocialiteUser
{
    $identity = new SocialiteUser;
    $identity->id = $id;
    $identity->email = $email;
    $identity->name = 'Ada Lovelace';

    return $identity;
}

function fakeSocialite(?SocialiteUser $identity = null, string $driver = 'github'): void
{
    $provider = Mockery::mock();
    $provider->shouldReceive('redirect')
        ->andReturn(new RedirectResponse('https://github.com/login/oauth/authorize'));
    $provider->shouldReceive('user')->andReturn($identity ?? socialiteIdentity());

    Socialite::shouldReceive('driver')->with($driver)->andReturn($provider);
}

it('redirects to the provider', function (): void {
    fakeSocialite();

    $this->get(route('social-auth.show', 'github'))
        ->assertRedirect('https://github.com/login/oauth/authorize');
});

it('signs a new user in from the provider callback', function (): void {
    fakeSocialite();

    $this->get(route('social-auth.update', 'github'))
        ->assertRedirect(route('dashboard', absolute: false));

    $user = User::query()->sole();

    $this->assertAuthenticatedAs($user);

    expect($user->hasVerifiedEmail())->toBeTrue()
        ->and(SocialAccount::query()->count())->toBe(1);
});

it('sends a user with two-factor enabled to the challenge instead of signing them in', function (): void {
    $user = User::factory()->create([
        'email' => 'ada@example.com',
        'two_factor_secret' => encrypt('secret'),
        'two_factor_recovery_codes' => encrypt(json_encode(['code1', 'code2'])),
        'two_factor_confirmed_at' => now(),
    ]);

    fakeSocialite();

    $this->get(route('social-auth.update', 'github'))
        ->assertRedirectToRoute('two-factor.login')
        ->assertSessionHas('login.id', $user->getKey());

    $this->assertGuest();
});

it('signs a user without two-factor straight in', function (): void {
    $user = User::factory()->withoutTwoFactor()->create(['email' => 'ada@example.com']);

    fakeSocialite();

    $this->get(route('social-auth.update', 'github'))
        ->assertRedirect(route('dashboard', absolute: false))
        ->assertSessionMissing('login.id');

    $this->assertAuthenticatedAs($user);
});

it('refuses the callback when the local account is unverified', function (): void {
    User::factory()->unverified()->create(['email' => 'ada@example.com']);

    fakeSocialite();

    $this->get(route('social-auth.update', 'github'))->assertForbidden();

    $this->assertGuest();
});

it('signs a new user in when google vouches for the provider email', function (): void {
    config()->set('services.google.client_id', 'client-id');
    fakeSocialite(socialiteIdentity()->setRaw(['email_verified' => true]), 'google');

    $this->get(route('social-auth.update', 'google'))
        ->assertRedirect(route('dashboard', absolute: false));

    $this->assertAuthenticatedAs(User::query()->sole());
});

it('refuses an unverified provider email', function (): void {
    config()->set('services.google.client_id', 'client-id');
    fakeSocialite(socialiteIdentity()->setRaw(['email_verified' => false]), 'google');

    $this->get(route('social-auth.update', 'google'))->assertForbidden();

    $this->assertGuest();

    expect(User::query()->exists())->toBeFalse();
});

it('refuses an empty provider email', function (): void {
    fakeSocialite(socialiteIdentity(email: ''));

    $this->get(route('social-auth.update', 'github'))->assertForbidden();

    $this->assertGuest();

    expect(User::query()->exists())->toBeFalse();
});

it('hides a provider that has no credentials configured', function (): void {
    config()->set('services.github.client_id', '');

    $this->get(route('social-auth.show', 'github'))->assertNotFound();
});

it('hides every provider while the feature is off', function (): void {
    config()->set('features.defaults.social-login-enabled', false);

    $this->get(route('social-auth.show', 'github'))->assertNotFound();
});

it('hides a provider this application does not know', function (): void {
    $this->get(route('social-auth.show', 'gitlab'))->assertNotFound();
});

it('offers the configured providers on the login page', function (): void {
    $this->get(route('login'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('socialProviders', ['github']));
});

it('signs a new user in when microsoft vouches for the domain of the email', function (): void {
    config()->set('services.microsoft.client_id', 'client-id');
    fakeSocialite(socialiteIdentity('tenant-1:object-1')->setRaw(['xms_edov' => true]), 'microsoft');

    $this->get(route('social-auth.update', 'microsoft'))
        ->assertRedirect(route('dashboard', absolute: false));

    $this->assertAuthenticatedAs(User::query()->sole());

    expect(SocialAccount::query()->sole()->provider_user_id)->toBe('tenant-1:object-1');
});

it('refuses a microsoft email whose domain is not verified', function (mixed $claim): void {
    config()->set('services.microsoft.client_id', 'client-id');
    User::factory()->create(['email' => 'ada@example.com']);
    fakeSocialite(socialiteIdentity('tenant-1:object-1')->setRaw(['xms_edov' => $claim]), 'microsoft');

    $this->get(route('social-auth.update', 'microsoft'))->assertForbidden();

    $this->assertGuest();

    expect(SocialAccount::query()->exists())->toBeFalse()
        ->and(User::query()->count())->toBe(1);
})->with([null, false, 0, 'false']);

it('sends a microsoft user with two-factor enabled to the challenge', function (): void {
    config()->set('services.microsoft.client_id', 'client-id');
    $user = User::factory()->create([
        'email' => 'ada@example.com',
        'two_factor_secret' => encrypt('secret'),
        'two_factor_recovery_codes' => encrypt(json_encode(['code1'])),
        'two_factor_confirmed_at' => now(),
    ]);
    fakeSocialite(socialiteIdentity('tenant-1:object-1')->setRaw(['xms_edov' => true]), 'microsoft');

    $this->get(route('social-auth.update', 'microsoft'))
        ->assertRedirectToRoute('two-factor.login')
        ->assertSessionHas('login.id', $user->getKey());

    $this->assertGuest();
});

it('hides microsoft while it has no credentials, on both routes', function (): void {
    config()->set('services.microsoft.client_id', '');

    $this->get(route('social-auth.show', 'microsoft'))->assertNotFound();
    $this->get(route('social-auth.update', 'microsoft'))->assertNotFound();
});

it('offers microsoft on the login page once it has credentials', function (): void {
    config()->set('services.microsoft.client_id', 'client-id');

    $this->get(route('login'))
        ->assertInertia(fn ($page) => $page->where('socialProviders', ['github', 'microsoft']));
});

it('sends microsoft the registered redirect address whatever host the request used', function (): void {
    config()->set('services.microsoft.client_id', 'client-id');
    config()->set('services.microsoft.client_secret', 'secret');

    app()->instance('request', Request::create('https://acme.other-host.test/auth/microsoft'));

    $location = Socialite::driver('microsoft')->stateless()->redirect()->getTargetUrl();

    parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

    expect($query['redirect_uri'])->toBe(config('services.microsoft.redirect'))
        ->and($query['redirect_uri'])->toStartWith('http')
        ->and($query['redirect_uri'])->not->toContain('other-host.test')
        ->and($query['scope'])->toContain('email');
});

/**
 * Points the real MicrosoftProvider at a mocked Microsoft through the
 * `guzzle` key of the service config, so the callback runs a signed ID token
 * through the same validation production does.
 *
 * @param  array<string, mixed>  $claims
 */
function useSignedMicrosoftToken(array $claims = [], string $tenant = 'organizations'): void
{
    config()->set('services.microsoft.client_id', MicrosoftFake::CLIENT);
    config()->set('services.microsoft.client_secret', 'secret');
    config()->set('services.microsoft.tenant', $tenant);
    config()->set('services.microsoft.guzzle', ['handler' => MicrosoftFake::stack($claims)]);
}

function microsoftCallback(TestCase $test, string $state = 'state-1'): TestResponse
{
    return $test->withSession(['state' => 'state-1'])
        ->get(route('social-auth.update', ['provider' => 'microsoft', 'code' => 'code-1', 'state' => $state]));
}

it('signs a user in from a signed ID token that carries xms_edov', function (): void {
    useSignedMicrosoftToken();

    microsoftCallback($this)->assertRedirect(route('dashboard', absolute: false));

    $user = User::query()->sole();

    $this->assertAuthenticatedAs($user);

    expect($user->email)->toBe('mallory@evil.test')
        ->and(SocialAccount::query()->sole()->provider_user_id)->toBe(MicrosoftFake::TID.':'.MicrosoftFake::OID);
});

it('refuses a signed ID token that lacks xms_edov and links nothing', function (mixed $claim): void {
    useSignedMicrosoftToken(['xms_edov' => $claim, 'email' => 'ada@example.com']);
    $victim = User::factory()->create(['email' => 'ada@example.com']);

    microsoftCallback($this)->assertForbidden();

    $this->assertGuest();

    expect(SocialAccount::query()->exists())->toBeFalse()
        ->and(User::query()->sole()->is($victim))->toBeTrue();
})->with([[null], [false], ['false']]);

it('sends a callback whose ID token is from another tenant back to the login page', function (): void {
    useSignedMicrosoftToken(tenant: '99999999-9999-4999-8999-999999999999');

    microsoftCallback($this)
        ->assertRedirectToRoute('login')
        ->assertSessionHas('status', __('ui.social_auth.failed', ['provider' => 'Microsoft']));

    $this->assertGuest();

    expect(User::query()->exists())->toBeFalse();
});

it('sends a callback with a state this browser did not start back to the login page', function (): void {
    useSignedMicrosoftToken();

    microsoftCallback($this, state: 'someone-elses-state')
        ->assertRedirectToRoute('login')
        ->assertSessionHas('status');

    $this->assertGuest();

    expect(User::query()->exists())->toBeFalse();
});

it('sends a callback with no stored state back to the login page', function (): void {
    useSignedMicrosoftToken();

    $this->get(route('social-auth.update', ['provider' => 'microsoft', 'code' => 'code-1', 'state' => 'state-1']))
        ->assertRedirectToRoute('login');

    $this->assertGuest();
});

it('sends a callback the driver refuses back to the login page without reporting it', function (): void {
    $provider = Mockery::mock();
    $provider->shouldReceive('user')->andThrow(new InvalidStateException);
    Socialite::shouldReceive('driver')->with('github')->andReturn($provider);

    $this->get(route('social-auth.update', 'github'))
        ->assertRedirectToRoute('login')
        ->assertSessionHas('status', __('ui.social_auth.failed', ['provider' => 'GitHub']));

    $this->assertGuest();
});

it('sends a provider error back to the login page without asking for a token', function (string $provider): void {
    config()->set("services.{$provider}.client_id", 'client-id');
    Socialite::shouldReceive('driver')->never();

    $this->get(route('social-auth.update', ['provider' => $provider, 'error' => 'access_denied', 'error_description' => 'The user cancelled']))
        ->assertRedirectToRoute('login')
        ->assertSessionHas('status');

    $this->assertGuest();
})->with(['github', 'google', 'microsoft']);

it('translates the failed sign-in message', function (): void {
    app()->setLocale('nl');

    expect(__('ui.social_auth.failed', ['provider' => 'Microsoft']))->toContain('Microsoft')->not->toBe('ui.social_auth.failed');
});

it('keeps the session cookie on the host that set it, so state does not cross hosts', function (): void {
    config()->set('session.domain');

    $cookie = $this->get(route('login'))->getCookie(config()->string('session.cookie'));

    // The Microsoft redirect URI is built from APP_URL. A flow started on
    // another host stores its state under a cookie the browser sends only to
    // that host, so the callback finds none and ends at the login page.
    expect($cookie->getDomain())->toBeNull();
});
