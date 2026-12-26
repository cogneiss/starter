<?php

declare(strict_types=1);

use App\Http\Middleware\EnforceTokenNetworkPolicy;
use App\Listeners\RecordApiTokenUse;
use App\Models\Activity;
use App\Models\ApiRequestLog;
use App\Models\ApiToken;
use App\Models\Organization;
use App\Models\User;
use App\Support\OrganizationContext;
use Illuminate\Contracts\Auth\Factory;
use Illuminate\Contracts\Routing\ResponseFactory;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Events\TokenAuthenticated;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * An API token can be pinned to addresses, repeated bad tokens are throttled
 * per address, and a token's last-use stamp no longer writes an audit row on
 * every call.
 */
beforeEach(function (): void {
    $this->organization = Organization::factory()->create();

    [$this->token, $this->bearer] = apiBearer($this->organization);
});

function callApi(mixed $test, string $bearer, string $ip = '203.0.113.5'): TestResponse
{
    resolve(Factory::class)->forgetGuards();

    return $test->withServerVariables(['REMOTE_ADDR' => $ip])->withHeader('Authorization', $bearer)->get('/api/v1/users');
}

function pinTokenTo(ApiToken $token, ?array $ranges): void
{
    $token->forceFill(['allowed_ip_ranges' => $ranges])->saveQuietly();
}

it('writes no audit row for a call and stamps last use at most once a minute', function (): void {
    $updates = fn (): int => Activity::withoutOrganizationScope()
        ->where('subject_type', $this->token->getMorphClass())
        ->where('subject_id', $this->token->id)
        ->where('event', 'updated')
        ->count();

    expect($this->token->fresh()->last_used_at)->toBeNull();

    callApi($this, $this->bearer)->assertOk();
    callApi($this, $this->bearer)->assertOk();

    $first = $this->token->fresh()->last_used_at;

    expect($first)->not->toBeNull()->and($updates())->toBe(0);

    $this->travel(30)->seconds();
    callApi($this, $this->bearer)->assertOk();

    expect($this->token->fresh()->last_used_at->equalTo($first))->toBeTrue();

    $this->travel(32)->seconds();
    callApi($this, $this->bearer)->assertOk();

    expect($this->token->fresh()->last_used_at->gt($first))->toBeTrue()
        ->and($updates())->toBe(0);
});

it('lets an address inside the token list through and refuses one outside with a logged 403', function (): void {
    pinTokenTo($this->token, ['203.0.113.0/24', '2001:db8::/32']);

    callApi($this, $this->bearer, '203.0.113.9')->assertOk();
    callApi($this, $this->bearer, '2001:db8::7')->assertOk();

    callApi($this, $this->bearer, '198.51.100.9')
        ->assertForbidden();

    expect(ApiRequestLog::withoutOrganizationScope()->where('status', 403)->count())->toBe(1);
});

it('adds no limit when the list is null or empty', function (): void {
    callApi($this, $this->bearer, '198.51.100.9')->assertOk();

    pinTokenTo($this->token, []);

    callApi($this, $this->bearer, '198.51.100.9')->assertOk();
});

it('refuses a missing address when the token is pinned', function (): void {
    pinTokenTo($this->token, ['203.0.113.0/24']);

    $middleware = resolve(EnforceTokenNetworkPolicy::class);
    $request = Request::create('/api/v1/users', 'GET', server: ['REMOTE_ADDR' => '']);
    $request->setUserResolver(fn () => (new User)->withAccessToken($this->token));

    expect(fn () => $middleware->handle($request, fn (): ResponseFactory|Response => response('ok')))
        ->toThrow(HttpException::class);
});

it('still applies the organization list to an address the token allows', function (): void {
    pinTokenTo($this->token, ['198.51.100.0/24']);
    $this->organization->forceFill(['allowed_ip_ranges' => [['cidr' => '203.0.113.0/24', 'label' => null]]])->save();

    callApi($this, $this->bearer, '198.51.100.9')
        ->assertForbidden();
});

it('creates a token with a list, drops blank lines and keeps the addresses out of the page and audit rows', function (): void {
    $user = User::factory()->forOrganization($this->organization)->create();

    $this->actingAs($user)->post(route('api-token.store'), [
        'name' => 'Pinned',
        'abilities' => ['read:users'],
        'allowed_ip_ranges' => "203.0.113.0/24\n\n  198.51.100.4  \r\n2001:db8::1\n",
    ])->assertRedirect(route('api-token.edit'));

    $token = ApiToken::withoutOrganizationScope()->where('name', 'Pinned')->sole();

    expect($token->allowed_ip_ranges)->toBe(['203.0.113.0/24', '198.51.100.4', '2001:db8::1']);

    $this->actingAs($user)->get(route('api-token.edit'))
        ->assertInertia(fn ($page) => $page
            ->where('tokens', fn ($tokens): bool => collect($tokens)->firstWhere('name', 'Pinned')['allowedIpCount'] === 3)
            ->missing('tokens.0.allowedIpRanges'));

    expect(json_encode(Activity::withoutOrganizationScope()->get()->toArray()))->not->toContain('198.51.100.4');
});

it('creates a token without a list as null', function (): void {
    $user = User::factory()->forOrganization($this->organization)->create();

    $this->actingAs($user)->post(route('api-token.store'), [
        'name' => 'Open',
        'abilities' => ['read:users'],
        'allowed_ip_ranges' => "\n \n",
    ])->assertRedirect(route('api-token.edit'));

    expect(ApiToken::withoutOrganizationScope()->where('name', 'Open')->sole()->allowed_ip_ranges)->toBeNull();
});

it('refuses an invalid range, too many entries and a non-string list', function (): void {
    $user = User::factory()->forOrganization($this->organization)->create();
    $payload = ['name' => 'Bad', 'abilities' => ['read:users']];

    $this->actingAs($user)->post(route('api-token.store'), [...$payload, 'allowed_ip_ranges' => "203.0.113.0/24\nnot-an-ip"])
        ->assertSessionHasErrors('allowed_ip_ranges');

    $this->actingAs($user)->post(route('api-token.store'), [...$payload, 'allowed_ip_ranges' => implode("\n", array_map(fn (int $i): string => '10.0.0.'.$i, range(1, 21)))])
        ->assertSessionHasErrors('allowed_ip_ranges');

    $this->actingAs($user)->post(route('api-token.store'), [...$payload, 'allowed_ip_ranges' => ['10.0.0.1']])
        ->assertSessionHasErrors('allowed_ip_ranges');

    expect(ApiToken::withoutOrganizationScope()->where('name', 'Bad')->exists())->toBeFalse();
});

it('answers 429 with Retry-After after the failed-attempt limit, even for a good token', function (): void {
    config()->set('api.failed_auth_per_minute', 3);

    foreach (range(1, 3) as $i) {
        callApi($this, 'Bearer '.Str::uuid().'|nope')->assertUnauthorized();
    }

    $good = callApi($this, $this->bearer)->assertStatus(429)->assertHeader('Retry-After');

    expect((int) $good->headers->get('Retry-After'))->toBeGreaterThan(0)
        ->and(collect(RateLimiter::attempts('api:failed-auth:203.0.113.5')))->not->toBeEmpty();

    callApi($this, $this->bearer, '203.0.113.99')->assertOk();

    $this->travel(61)->seconds();

    callApi($this, $this->bearer)->assertOk();
});

it('never counts good requests or 403s against the limit', function (): void {
    config()->set('api.failed_auth_per_minute', 2);
    pinTokenTo($this->token, ['198.51.100.0/24']);

    foreach (range(1, 4) as $i) {
        callApi($this, $this->bearer, '203.0.113.5')->assertForbidden();
    }

    callApi($this, $this->bearer, '198.51.100.1')->assertOk();
});

it('writes last use inside a bypass with row security on', function (): void {
    if (DB::getDriverName() !== 'pgsql'
        || DB::selectOne("select 1 as present from pg_roles where rolname = 'starter_rls_probe'") === null
        || ! DB::selectOne("select pg_has_role(current_user, 'starter_rls_probe', 'member') as member")->member) {
        if (getenv('CI') !== false && getenv('CI') !== '') {
            $this->fail('CI must run PostgreSQL with the starter_rls_probe role created; this test may not skip there.');
        }

        $this->markTestSkipped('Needs PostgreSQL and the starter_rls_probe role.');
    }

    resolve(OrganizationContext::class)->forget();

    config()->set('database.rls.enabled', true);
    DB::statement('GRANT SELECT, INSERT, UPDATE, DELETE ON ALL TABLES IN SCHEMA public TO starter_rls_probe');
    DB::statement('GRANT USAGE, SELECT ON ALL SEQUENCES IN SCHEMA public TO starter_rls_probe');
    DB::statement('SET LOCAL ROLE starter_rls_probe');

    callApi($this, $this->bearer)->assertOk();

    config()->set('database.rls.enabled', false);

    expect(ApiToken::withoutOrganizationScope()->find($this->token->id)->last_used_at)->not->toBeNull();
})->group('pgsql');

it('counts failures from one IPv6 /64 against the same limit', function (): void {
    config()->set('api.failed_auth_per_minute', 3);

    foreach (['2001:db8:1:2::1', '2001:db8:1:2::2', '2001:db8:1:2:aaaa::3'] as $ip) {
        callApi($this, 'Bearer '.Str::uuid().'|nope', $ip)->assertUnauthorized();
    }

    callApi($this, 'Bearer '.Str::uuid().'|nope', '2001:db8:1:2:ffff:ffff:ffff:ffff')->assertStatus(429);
    callApi($this, 'Bearer '.Str::uuid().'|nope', '2001:db8:1:3::1')->assertUnauthorized();
});

it('leaves a token that is not an api token alone when it authenticates', function (): void {
    $token = new PersonalAccessToken;

    resolve(RecordApiTokenUse::class)->handle(new TokenAuthenticated($token));

    expect($token->last_used_at)->toBeNull();
});
