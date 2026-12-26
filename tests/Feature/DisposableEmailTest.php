<?php

declare(strict_types=1);

use App\Actions\CreateUser;
use App\Exceptions\DisposableEmailException;
use App\Imports\OrganizationInvitationImport;
use App\Models\Activity;
use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\WaitlistEntry;
use App\Support\DisposableEmail;
use App\Support\OrganizationContext;
use Illuminate\Contracts\Auth\Factory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;

function disposableSocial(string $email): void
{
    config()->set('features.defaults.social-login-enabled', true);
    config()->set('services.github.client_id', 'client-id');

    $identity = new SocialiteUser;
    $identity->id = 'gh-1';
    $identity->email = $email;
    $identity->name = 'Ada';

    $provider = Mockery::mock();
    $provider->shouldReceive('redirect')->andReturn(new RedirectResponse('https://github.com'));
    $provider->shouldReceive('user')->andReturn($identity);
    Socialite::shouldReceive('driver')->with('github')->andReturn($provider);
}

it('refuses a registration, a waitlist entry and a profile change with a field error', function (): void {
    $this->post(route('register.store'), [
        '_friction' => frictionToken(),
        'name' => 'Test User',
        'email' => 'ada@mailinator.com',
        'password' => 'password1234',
        'password_confirmation' => 'password1234',
        'terms' => true,
    ])->assertSessionHasErrors(['email' => __('ui.email_blocking.refused')]);

    $this->post(route('waitlist.store'), ['_friction' => frictionToken(), 'email' => 'ada@yopmail.com'])
        ->assertSessionHasErrors('email');

    $user = User::factory()->create(['email' => 'old@example.com']);

    $this->actingAs($user)
        ->patch(route('user-profile.update'), ['name' => 'Ada', 'email' => 'ada@mailinator.com'])
        ->assertSessionHasErrors('email');

    expect(User::query()->where('email', 'ada@mailinator.com')->exists())->toBeFalse()
        ->and(WaitlistEntry::query()->count())->toBe(0);
});

it('keeps an unchanged blocked address on the profile form', function (): void {
    $user = User::factory()->create(['email' => 'old@mailinator.com']);

    $this->actingAs($user)
        ->patch(route('user-profile.update'), ['name' => 'New Name', 'email' => 'old@mailinator.com'])
        ->assertSessionHasNoErrors();

    expect($user->refresh()->name)->toBe('New Name');
});

it('refuses an invitation through the form, the import and the API', function (): void {
    Notification::fake();
    $organization = Organization::factory()->create();
    $owner = User::factory()->forOrganization($organization)->create();

    $this->actingAs($owner)
        ->post(route('organization-invitation.store'), ['email' => 'ada@mailinator.com', 'role' => 'Member'])
        ->assertSessionHasErrors('email');

    resolve(OrganizationContext::class)->runAs($organization, function () use ($owner): void {
        expect(fn () => resolve(OrganizationInvitationImport::class)->handle($owner, ['email' => 'ada@mailinator.com', 'role' => 'Member']))
            ->toThrow(ValidationException::class);
    });

    [, $bearer] = apiBearer($organization, ['read:organization-invitations', 'write:organization-invitations'], $owner);

    resolve(Factory::class)->forgetGuards();
    $this->flushHeaders();
    $this->withHeaders(['Authorization' => $bearer, 'Idempotency-Key' => (string) Str::uuid()])
        ->postJson('/api/v1/organization-invitations', ['email' => 'ada@mailinator.com', 'role' => 'Member'])
        ->assertUnprocessable();

    expect(OrganizationInvitation::withoutOrganizationScope()->where('email', 'ada@mailinator.com')->exists())->toBeFalse();
});

it('answers a first social sign-in with a blocked address with the friendly 403 and creates no user', function (): void {
    disposableSocial('ada@mailinator.com');

    $this->get(route('social-auth.update', 'github'))->assertForbidden();

    expect(User::query()->count())->toBe(0)
        ->and(SocialAccount::query()->count())->toBe(0);
});

it('still signs in an existing account whose address is blocked', function (): void {
    $user = User::factory()->withoutTwoFactor()->create(['email' => 'ada@mailinator.com']);
    disposableSocial('ada@mailinator.com');

    $this->get(route('social-auth.update', 'github'))->assertRedirect(route('dashboard', absolute: false));

    $this->assertAuthenticatedAs($user);
});

it('lets an admin unblock a domain, audits it, and signup then works', function (): void {
    $admin = User::factory()->superAdmin()->create();

    $this->actingAs($admin)
        ->patch(route('admin.settings.update'), [
            'signup_mode' => 'open',
            'ai_kill_switch' => false,
            'allowed_email_senders' => " Mailinator.com \nada@yopmail.com\nmailinator.com",
        ])
        ->assertRedirectToRoute('admin.settings.edit');

    $audit = Activity::withoutOrganizationScope()->where('log_name', 'admin')->sole();

    expect($audit->properties['key'])->toBe('allowed_email_senders')
        ->and($audit->properties['old'])->toBe('')
        ->and($audit->properties['new'])->toBe("ada@yopmail.com\nmailinator.com");

    $this->actingAs($admin)
        ->get(route('admin.settings.edit'))
        ->assertInertia(fn ($page) => $page->where('settings.allowed_email_senders', "ada@yopmail.com\nmailinator.com"));

    auth()->logout();

    $this->post(route('register.store'), [
        '_friction' => frictionToken(),
        'name' => 'Test User',
        'email' => 'ada@mailinator.com',
        'password' => 'password1234',
        'password_confirmation' => 'password1234',
        'terms' => true,
    ])->assertRedirectToRoute('dashboard');
});

it('refuses a malformed line in the unblock list', function (): void {
    $this->actingAs(User::factory()->superAdmin()->create())
        ->patch(route('admin.settings.update'), [
            'signup_mode' => 'open',
            'ai_kill_switch' => false,
            'allowed_email_senders' => "mailinator.com\nnot a domain",
        ])
        ->assertSessionHasErrors('allowed_email_senders');
});

it('hides the unblock list from a non-admin with a 404', function (): void {
    $this->actingAs(User::factory()->create())
        ->patch(route('admin.settings.update'), ['signup_mode' => 'open', 'ai_kill_switch' => false, 'allowed_email_senders' => 'mailinator.com'])
        ->assertNotFound();
});

it('blocks a blocklisted domain written with fullwidth or ideographic characters', function (string $email): void {
    $organization = Organization::factory()->create();
    $owner = User::factory()->forOrganization($organization)->create();

    expect(resolve(DisposableEmail::class)->isBlocked($email))->toBeTrue()
        ->and(fn () => resolve(CreateUser::class)->handle(['name' => 'Ada', 'email' => $email], 'correct-horse-9!'))
        ->toThrow(DisposableEmailException::class);

    resolve(OrganizationContext::class)->runAs($organization, function () use ($email): void {
        $import = resolve(OrganizationInvitationImport::class);

        expect(Validator::make(['email' => $email, 'role' => 'Member'], $import->rules())->fails())->toBeTrue();
    });
})->with(['fullwidth m' => ['q@ｍailinator.com'], 'ideographic dot' => ['b@mailinator。com']]);
