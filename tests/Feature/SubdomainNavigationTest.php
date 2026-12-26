<?php

declare(strict_types=1);

use App\Auth\Contracts\OrganizationResolver;
use App\Auth\Resolvers\DomainOrganizationResolver;
use App\Auth\Resolvers\SessionOrganizationResolver;
use App\Auth\Resolvers\SubdomainOrganizationResolver;
use App\Contracts\ErrorReporter;
use App\Enums\MembershipStatus;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\ImpersonationLog;
use App\Models\OnboardingProgress;
use App\Models\Organization;
use App\Models\OrganizationExport;
use App\Models\OrganizationMembership;
use App\Models\SavedSearch;
use App\Models\SupportAccessGrant;
use App\Models\User;
use App\Models\WebhookEndpoint;
use App\Support\Impersonation;
use App\Support\OrganizationContext;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;

beforeEach(function (): void {
    config()->set('app.url', 'https://starter.test');
    config()->set('organizations.apex_hosts', []);
    useResolver('subdomain', SubdomainOrganizationResolver::class);

    $this->home = Organization::factory()->create(['name' => 'Home', 'slug' => 'home-org']);
    $this->other = Organization::factory()->create(['name' => 'Other', 'slug' => 'other-org']);
    $this->user = User::factory()->forOrganization($this->home)->create();
});

/**
 * The provider reads the resolver key at boot, so a test sets both.
 *
 * @param  class-string<OrganizationResolver>  $resolver
 */
function useResolver(string $key, string $resolver): void
{
    config()->set('organizations.resolver', $key);
    app()->bind(OrganizationResolver::class, $resolver);
}

/**
 * @return array<string, string>
 */
function inertiaHeaders(): array
{
    return [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) resolve(HandleInertiaRequests::class)->version(request()),
    ];
}

function enroll(User $user, Organization $organization, MembershipStatus $status = MembershipStatus::Active): void
{
    OrganizationMembership::factory()->create([
        'organization_id' => $organization->id,
        'user_id' => $user->id,
        'status' => $status,
    ]);
}

/**
 * The context is a singleton and outlives a request inside one test.
 */
function unbind(): void
{
    resolve(OrganizationContext::class)->forget();
}

function expectLocationAnswer(TestResponse $response, string $url): void
{
    $response->assertStatus(409)
        ->assertHeader('X-Inertia-Location', $url)
        ->assertHeaderMissing('Location');
}

function expectRedirect(TestResponse $response, int $status, string $url): void
{
    $response->assertStatus($status)
        ->assertHeader('Location', $url)
        ->assertHeaderMissing('X-Inertia-Location');
}

it('sends a member on the main host to the same page on their organization', function (): void {
    $response = $this->actingAs($this->user)->get('https://starter.test/dashboard?b=2&a=1');

    expectRedirect($response, 302, 'https://home-org.starter.test/dashboard?b=2&a=1');
});

it('picks the home organization', function (string $case): void {
    $current = Organization::factory()->create(['name' => 'Zulu', 'slug' => 'current-org']);
    $user = User::factory()->forOrganization($current)->create();

    if ($case === 'qualifies') {
        $first = Organization::factory()->create(['name' => 'Alpha', 'slug' => 'alpha-org']);
        enroll($user, $first);
        $expected = 'current-org';
    } else {
        foreach (['ffffffff-0000-4000-8000-000000000002' => 'larger-id', '00000000-0000-4000-8000-000000000001' => 'smaller-id'] as $id => $slug) {
            enroll($user, Organization::factory()->create(['id' => $id, 'name' => 'Alpha', 'slug' => $slug]));
        }

        match ($case) {
            'null' => $user->forceFill(['current_organization_id' => null])->save(),
            'archived' => $current->delete(),
            'suspended' => OrganizationMembership::query()->where('organization_id', $current->id)->update(['status' => MembershipStatus::Suspended]),
            'not a member' => $user->forceFill(['current_organization_id' => $this->other->id])->save(),
            'unservable' => DB::table('organizations')->where('id', $current->id)->update(['slug' => 'Acme']),
        };
        $expected = 'smaller-id';
    }

    $response = $this->actingAs($user->fresh())->get('https://starter.test/dashboard');

    expectRedirect($response, 302, "https://{$expected}.starter.test/dashboard");
})->with(['qualifies', 'null', 'archived', 'suspended', 'not a member', 'unservable']);

it('answers the same on every subdomain that binds nothing', function (): void {
    $archived = Organization::factory()->create(['slug' => 'archived-org']);
    enroll($this->user, $archived);
    $archived->delete();

    enroll($this->user, Organization::factory()->create(['slug' => 'suspended-org']), MembershipStatus::Suspended);

    foreach (['other-org', 'nosuchorg', 'www', 'archived-org', 'suspended-org'] as $label) {
        unbind();

        $response = $this->actingAs($this->user)->get("https://{$label}.starter.test/settings/members");

        expectRedirect($response, 302, 'https://home-org.starter.test/dashboard');
    }
});

it('answers an Inertia visit with a location response', function (string $url, string $target): void {
    $response = $this->actingAs($this->user)->get($url, inertiaHeaders());

    expectLocationAnswer($response, $target);
})->with([
    'apex' => ['https://starter.test/dashboard?b=2&a=1', 'https://home-org.starter.test/dashboard?b=2&a=1'],
    'foreign subdomain' => ['https://other-org.starter.test/settings/members', 'https://home-org.starter.test/dashboard'],
]);

it('sends a write with no organization to the dashboard', function (): void {
    $target = 'https://home-org.starter.test/dashboard';
    $this->actingAs($this->user);

    expectRedirect($this->post('https://starter.test/settings/saved-searches', ['name' => 'Mine']), 303, $target);
    expectRedirect($this->patch('https://starter.test/settings/organization', ['name' => 'Renamed']), 303, $target);
    expectLocationAnswer($this->post('https://starter.test/settings/saved-searches', ['name' => 'Mine'], inertiaHeaders()), $target);
    expectLocationAnswer($this->patch('https://starter.test/settings/organization', ['name' => 'Renamed'], inertiaHeaders()), $target);

    expect(SavedSearch::withoutOrganizationScope()->count())->toBe(0)
        ->and($this->home->fresh()->name)->toBe('Home');
});

it('still offers organization creation to someone with no organization', function (bool $archivedMembership): void {
    $user = User::factory()->create();

    if ($archivedMembership) {
        $archived = Organization::factory()->create();
        enroll($user, $archived);
        $archived->delete();
    }

    $response = $this->actingAs($user)->get('https://starter.test/dashboard');

    expectRedirect($response, 302, 'https://starter.test/organizations/create');
})->with(['no membership' => false, 'archived only' => true]);

it('falls back when the only organization has no servable slug', function (string $slug): void {
    DB::table('organizations')->where('id', $this->home->id)->update(['slug' => $slug]);

    $response = $this->actingAs($this->user)->get('https://starter.test/dashboard');

    expectRedirect($response, 302, 'https://starter.test/organizations/create');

    preg_match_all('#https?://([^/\s"\';,>]+)#', implode("\n", array_merge(...array_values($response->headers->all()))), $matches);

    // The content security policy names the font host on every response. It is
    // the one fixed exception; a slug that leaks into any header still fails.
    expect(array_values(array_unique(array_diff($matches[1], ['fonts.bunny.net']))))->toBe(['starter.test']);
})->with([
    'reserved' => 'admin',
    'upper case' => 'Acme',
    '64 characters' => str_repeat('a', 64),
    'slash' => 'x/y',
    'hash' => 'x#',
]);

it('never builds the target from the request host', function (): void {
    TrustProxies::at('*');

    try {
        foreach ([
            $this->actingAs($this->user)->get('https://evil.example/dashboard'),
            $this->actingAs($this->user)->get('https://starter.test/dashboard', ['X-Forwarded-Host' => 'evil.example']),
        ] as $response) {
            $response->assertStatus(302);

            expect(parse_url((string) $response->headers->get('Location'), PHP_URL_HOST))->toBe('home-org.starter.test')
                ->and((string) $response->headers)->not->toContain('evil.example');
        }

        // Proof the forwarded host was in play: the request no longer counts
        // as the main host, so its query is dropped. The target is still home.
        expectRedirect(
            $this->actingAs($this->user)->get('https://starter.test/dashboard?a=1', ['X-Forwarded-Host' => 'evil.example']),
            302,
            'https://home-org.starter.test/dashboard',
        );
    } finally {
        TrustProxies::flushState();
    }
});

it('switcher sends an Inertia visit to the chosen organization', function (): void {
    enroll($this->user, $this->other);

    $response = $this->actingAs($this->user)->put(
        'https://home-org.starter.test/organization-switch',
        ['organization' => $this->other->id],
        inertiaHeaders(),
    );

    expectLocationAnswer($response, 'https://other-org.starter.test/dashboard');
    expect($this->user->fresh()->current_organization_id)->toBe($this->other->id);
});

it('switcher redirects a plain request to the chosen organization', function (): void {
    enroll($this->user, $this->other);

    $response = $this->actingAs($this->user)->put('https://home-org.starter.test/organization-switch', ['organization' => $this->other->id]);

    expectRedirect($response, 303, 'https://other-org.starter.test/dashboard');
    expect($this->user->fresh()->current_organization_id)->toBe($this->other->id);
});

it('switcher refuses an organization the user is not active in', function (bool $suspended): void {
    if ($suspended) {
        enroll($this->user, $this->other, MembershipStatus::Suspended);
    }

    $this->actingAs($this->user)
        ->put('https://home-org.starter.test/organization-switch', ['organization' => $this->other->id])
        ->assertForbidden()
        ->assertHeaderMissing('Location')
        ->assertHeaderMissing('X-Inertia-Location');

    expect($this->user->fresh()->current_organization_id)->toBe($this->home->id);
})->with(['not a member' => false, 'suspended' => true]);

it('switcher refuses an archived organization', function (): void {
    enroll($this->user, $this->other);
    $this->other->delete();
    $referer = 'https://home-org.starter.test/dashboard';

    foreach ([[302, []], [303, inertiaHeaders()]] as [$status, $headers]) {
        unbind();

        $response = $this->actingAs($this->user)->put(
            'https://home-org.starter.test/organization-switch',
            ['organization' => $this->other->id],
            ['Referer' => $referer, ...$headers],
        );

        expectRedirect($response, $status, $referer);
        $response->assertSessionHasErrors('organization');
    }

    expect($this->user->fresh()->current_organization_id)->toBe($this->home->id);
});

it('switcher stays put when the chosen organization has no servable host', function (): void {
    enroll($this->user, $this->other);
    DB::table('organizations')->where('id', $this->other->id)->update(['slug' => 'Acme']);
    $referer = 'https://home-org.starter.test/dashboard';

    foreach ([[302, []], [303, inertiaHeaders()]] as [$status, $headers]) {
        unbind();
        $this->user->forceFill(['current_organization_id' => $this->home->id])->save();

        $response = $this->actingAs($this->user)->put(
            'https://home-org.starter.test/organization-switch',
            ['organization' => $this->other->id],
            ['Referer' => $referer, ...$headers],
        );

        expectRedirect($response, $status, $referer);
        expect($this->user->fresh()->current_organization_id)->toBe($this->other->id);
    }
});

it('does not switch from a host that binds nothing', function (string $host): void {
    Organization::factory()->create(['slug' => 'foreign-org']);
    enroll($this->user, $this->other);
    $url = "https://{$host}/organization-switch";
    $this->actingAs($this->user);

    expectRedirect($this->put($url, ['organization' => $this->other->id]), 303, 'https://home-org.starter.test/dashboard');
    expectLocationAnswer($this->put($url, ['organization' => $this->other->id], inertiaHeaders()), 'https://home-org.starter.test/dashboard');

    expect($this->user->fresh()->current_organization_id)->toBe($this->home->id);
})->with(['apex' => 'starter.test', 'foreign subdomain' => 'foreign-org.starter.test']);

it('leaves the other resolver modes alone', function (string $mode, string $resolver): void {
    useResolver($mode, $resolver);
    enroll($this->user, $this->other);
    $this->user->forceFill(['current_organization_id' => null])->save();

    expectRedirect($this->actingAs($this->user)->get('https://starter.test/dashboard'), 302, 'https://starter.test/organizations/create');

    $referer = 'https://starter.test/dashboard';

    foreach ([[302, [], $this->other], [303, inertiaHeaders(), $this->home]] as [$status, $headers, $chosen]) {
        unbind();
        $this->user->forceFill(['current_organization_id' => $chosen->is($this->home) ? $this->other->id : $this->home->id])->save();

        // A fresh instance: the last request cached the current organization.
        $response = $this->actingAs($this->user->fresh())->put(
            'https://starter.test/organization-switch',
            ['organization' => $chosen->id],
            ['Referer' => $referer, ...$headers],
        );

        expectRedirect($response, $status, $referer);
        expect($this->user->fresh()->current_organization_id)->toBe($chosen->id);
    }
})->with([
    'session' => ['session', SessionOrganizationResolver::class],
    'domain' => ['domain', DomainOrganizationResolver::class],
]);

it('redirects before a model is bound', function (): void {
    $export = OrganizationExport::factory()->ready()->create(['organization_id' => $this->home->id]);
    $webhook = WebhookEndpoint::factory()->create(['organization_id' => $this->home->id]);
    $reporter = $this->spy(ErrorReporter::class);
    $path = "/settings/organization/exports/{$export->id}/download";
    $delete = "/settings/webhooks/{$webhook->id}";
    $dashboard = 'https://home-org.starter.test/dashboard';
    $this->actingAs($this->user);

    expectRedirect($this->get('https://starter.test'.$path), 302, 'https://home-org.starter.test'.$path);
    expectRedirect($this->delete('https://starter.test'.$delete), 303, $dashboard);
    expectRedirect($this->get('https://other-org.starter.test'.$path), 302, $dashboard);
    expectRedirect($this->delete('https://other-org.starter.test'.$delete), 303, $dashboard);
    expectLocationAnswer($this->delete('https://starter.test'.$delete, [], inertiaHeaders()), $dashboard);

    $reporter->shouldNotHaveReceived('report');

    expect(WebhookEndpoint::withoutOrganizationScope()->whereKey($webhook->id)->exists())->toBeTrue();
});

it('falls back before a model is bound', function (string $case): void {
    $export = OrganizationExport::factory()->ready()->create(['organization_id' => $this->home->id]);
    $webhook = WebhookEndpoint::factory()->create(['organization_id' => $this->home->id]);
    $user = $this->user;

    if ($case === 'no home') {
        $user = User::factory()->create();
    } else {
        useResolver('session', SessionOrganizationResolver::class);
        $user->forceFill(['current_organization_id' => null])->save();
    }

    $response = $case === 'inertia delete'
        ? $this->actingAs($user)->delete("https://starter.test/settings/webhooks/{$webhook->id}", [], inertiaHeaders())
        : $this->actingAs($user)->get("https://starter.test/settings/organization/exports/{$export->id}/download");

    expectRedirect($response, $case === 'inertia delete' ? 303 : 302, 'https://starter.test/organizations/create');
})->with(['no home', 'session', 'inertia delete']);

it('still reports a missing organization that is a bug', function (bool $guarded): void {
    Route::middleware($guarded ? ['web', 'auth', 'organization'] : ['web', 'auth'])
        ->get('/_test/bug', function (): void {
            unbind();
            WebhookEndpoint::query()->get();
        });
    $reporter = $this->spy(ErrorReporter::class);
    $host = $guarded ? 'home-org.starter.test' : 'starter.test';

    $this->actingAs($this->user)->getJson("https://{$host}/_test/bug")->assertStatus(500);

    $reporter->shouldHaveReceived('report')->once();
})->with(['route without the middleware' => false, 'after the middleware passed' => true]);

it('never sends a JSON or precognition request to another host', function (string $case): void {
    $this->actingAs($this->user);

    $response = match ($case) {
        'search' => $this->get('https://starter.test/search?q=a', ['Accept' => 'application/json']),
        'ai draft' => $this->postJson('https://starter.test/ai/draft'),
        'precognition' => $this->patch('https://starter.test/settings/organization', [], ['Precognition' => 'true']),
    };

    expectRedirect($response, 302, 'https://starter.test/organizations/create');
})->with(['search', 'ai draft', 'precognition']);

it('keeps the scheme and port of the app url', function (): void {
    config()->set('app.url', 'http://starter.test:8000');

    $response = $this->actingAs($this->user)->get('http://starter.test:8000/dashboard?b=2&a=1');

    expectRedirect($response, 302, 'http://home-org.starter.test:8000/dashboard?b=2&a=1');
});

it('ends on the home host after one hop', function (string $case): void {
    $user = $this->user;

    if ($case === 'two factor') {
        $this->home->forceFill(['require_two_factor' => true])->save();
        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();
    }

    if ($case === 'onboarding') {
        OnboardingProgress::withoutOrganizationScope()->delete();
    }

    $location = (string) $this->actingAs($user)->get('https://starter.test/dashboard')->headers->get('Location');
    expect($location)->toBe('https://home-org.starter.test/dashboard');
    unbind();

    $response = $this->actingAs($user)->get($location);

    if ($case === 'normal') {
        $response->assertOk();

        return;
    }

    $response->assertRedirect();

    expect(parse_url((string) $response->headers->get('Location'), PHP_URL_HOST))->toBe('home-org.starter.test');
})->with(['normal', 'two factor', 'onboarding']);

it('sends a guest to sign in on the same host', function (): void {
    $response = $this->get('https://home-org.starter.test/dashboard');

    expectRedirect($response, 302, 'https://home-org.starter.test/login');
});

it('keeps the any-host pages reachable', function (): void {
    foreach (['organization.create', 'organization-join.index', 'organization-archived.index', 'user-profile.edit'] as $name) {
        foreach (['starter.test', 'other-org.starter.test'] as $host) {
            unbind();

            $this->actingAs($this->user)->get("https://{$host}".route($name, absolute: false))->assertOk();
        }
    }
});

it('answers a HEAD request like a GET', function (): void {
    $response = $this->actingAs($this->user)->call('HEAD', 'https://starter.test/dashboard?a=1');

    expectRedirect($response, 302, 'https://home-org.starter.test/dashboard?a=1');
});

it('signs a deactivated user out before any redirect', function (): void {
    $this->user->forceFill(['is_active' => false])->save();

    $response = $this->actingAs($this->user)->get('https://starter.test/dashboard');

    expectRedirect($response, 302, 'https://starter.test/login');
    $this->assertGuest();
});

it('asks an unverified user to verify on the host they came in on', function (): void {
    $this->user->forceFill(['email_verified_at' => null])->save();

    $response = $this->actingAs($this->user)->get('https://starter.test/dashboard');

    expectRedirect($response, 302, 'https://starter.test'.route('verification.notice', absolute: false));
});

it('ends a grant-backed impersonation on a host that binds nothing', function (): void {
    config()->set('features.defaults.impersonation-enabled', true);
    config()->set('impersonation.require_customer_grant', true);

    $admin = User::factory()->superAdmin()->create();
    $grant = SupportAccessGrant::factory()->create(['organization_id' => $this->home->id]);
    $log = ImpersonationLog::factory()->create([
        'impersonator_user_id' => $admin->id,
        'impersonated_user_id' => $this->user->id,
        'organization_id' => $this->home->id,
        'support_access_grant_id' => $grant->id,
    ]);

    $response = $this->actingAs($this->user)
        ->withSession([Impersonation::USER_KEY => $admin->id, Impersonation::LOG_KEY => $log->id])
        ->get('https://starter.test/dashboard');

    expectRedirect($response, 302, 'https://starter.test/dashboard');
    $response->assertSessionMissing(Impersonation::USER_KEY);
    $this->assertAuthenticatedAs($admin);
});
