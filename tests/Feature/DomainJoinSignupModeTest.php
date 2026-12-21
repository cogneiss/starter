<?php

declare(strict_types=1);

use App\Enums\DomainJoinMode;
use App\Enums\PlatformSettingKey;
use App\Enums\SignupMode;
use App\Models\Organization;
use App\Models\OrganizationAccessRequest;
use App\Models\OrganizationDomain;
use App\Models\OrganizationMembership;
use App\Models\User;
use App\Support\PlatformSettings;
use Illuminate\Http\RedirectResponse;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Tests\TestCase;

function domainJoinSignupActor(User $user): TestCase
{
    test()->flushSession();
    auth()->forgetGuards();

    return test()->actingAs($user);
}

beforeEach(function (): void {
    $this->organization = Organization::factory()->create();
    User::factory()->forOrganization($this->organization)->create();
    $this->domain = OrganizationDomain::factory()->verified()->create([
        'organization_id' => $this->organization->id,
        'domain' => 'acme.com',
        'join_mode' => DomainJoinMode::Auto,
    ]);
});

function domainJoinMode(SignupMode $mode): void
{
    resolve(PlatformSettings::class)->set(PlatformSettingKey::SignupMode, $mode->value);
}

function domainJoinRegister(string $email)
{
    return test()->post(route('register.store'), [
        '_friction' => frictionToken(),
        'name' => 'Test User',
        'email' => $email,
        'password' => 'password1234',
        'password_confirmation' => 'password1234',
    ]);
}

function domainJoinSocial(string $email): void
{
    config()->set('features.defaults.social-login-enabled', true);
    config()->set('services.github.client_id', 'client-id');

    $identity = new SocialiteUser;
    $identity->id = 'gh-'.$email;
    $identity->email = $email;
    $identity->name = 'Ada';

    $provider = Mockery::mock();
    $provider->shouldReceive('redirect')->andReturn(new RedirectResponse('https://github.com'));
    $provider->shouldReceive('user')->andReturn($identity);
    Socialite::shouldReceive('driver')->with('github')->andReturn($provider);
}

it('never lets a verified domain admit registration beyond the mode', function (SignupMode $mode): void {
    domainJoinMode($mode);

    $response = domainJoinRegister('new@acme.com');

    if ($mode === SignupMode::Open) {
        $response->assertRedirectToRoute('dashboard');
        expect(User::query()->where('email', 'new@acme.com')->exists())->toBeTrue()
            ->and(OrganizationMembership::query()->where('organization_id', $this->organization->id)->count())->toBe(1);

        return;
    }

    $response->assertForbidden();
    expect(User::query()->where('email', 'new@acme.com')->exists())->toBeFalse();
})->with(SignupMode::cases());

it('refuses a domain match with the same answer as any other stranger', function (SignupMode $mode): void {
    if ($mode === SignupMode::Open) {
        expect(true)->toBeTrue();

        return;
    }

    domainJoinMode($mode);

    $matching = domainJoinRegister('new@acme.com');
    $other = domainJoinRegister('new@elsewhere.com');

    expect($matching->status())->toBe($other->status())
        ->and($matching->exception?->getMessage())->toBe($other->exception?->getMessage());
})->with(SignupMode::cases());

it('applies the mode to a new social sign-in with a matching domain', function (SignupMode $mode): void {
    domainJoinMode($mode);
    domainJoinSocial('social@acme.com');

    $response = $this->get(route('social-auth.update', 'github'));

    if ($mode === SignupMode::Open) {
        $response->assertRedirect(route('dashboard', absolute: false));
        expect(User::query()->where('email', 'social@acme.com')->exists())->toBeTrue();

        return;
    }

    $response->assertForbidden();
    expect(User::query()->where('email', 'social@acme.com')->exists())->toBeFalse();
})->with(SignupMode::cases());

it('lets an existing account join automatically and ask for access in every mode', function (SignupMode $mode): void {
    domainJoinMode($mode);
    $person = User::factory()->create(['email' => 'ada@acme.com']);

    domainJoinSignupActor($person)
        ->post(route('organization-join.store'), ['domain_id' => $this->domain->id])
        ->assertRedirect(route('dashboard'));

    expect(OrganizationMembership::query()->where('organization_id', $this->organization->id)->where('user_id', $person->id)->exists())->toBeTrue();

    $this->domain->forceFill(['join_mode' => DomainJoinMode::Request])->save();
    $asker = User::factory()->create(['email' => 'bob@acme.com']);

    domainJoinSignupActor($asker)
        ->post(route('organization-join.store'), ['domain_id' => $this->domain->id])
        ->assertRedirect(route('organization-join.index'));

    expect(OrganizationAccessRequest::withoutOrganizationScope()->where('user_id', $asker->id)->exists())->toBeTrue();
})->with(SignupMode::cases());

it('offers joinable organizations to a new open-mode account after it registers', function (): void {
    domainJoinRegister('fresh@acme.com')->assertRedirectToRoute('dashboard');

    $fresh = User::query()->where('email', 'fresh@acme.com')->sole();
    $fresh->markEmailAsVerified();

    domainJoinSignupActor($fresh)->get(route('organization-join.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('organizations', 1));
});
