<?php

declare(strict_types=1);

use App\Actions\DisableUser;
use App\Actions\EnableUser;
use App\Enums\MembershipStatus;
use App\Enums\PlatformSettingKey;
use App\Models\ApiRequestLog;
use App\Models\Organization;
use App\Models\User;
use App\Support\PlatformSettings;
use Illuminate\Contracts\Auth\Factory;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;

/**
 * The remote endpoint is registered at boot from config, so a test that wants
 * it on sets the flag and loads routes/ai.php the way the provider would.
 */
function enableRemoteMcp(): void
{
    config(['ai.mcp.remote_enabled' => true]);

    Route::group([], base_path('routes/ai.php'));
    resolve(Router::class)->getRoutes()->refreshNameLookups();
    resolve(Router::class)->getRoutes()->refreshActionLookups();
}

/**
 * @param  array<string, mixed>  $params
 * @param  array<string, string>  $headers
 * @param  array<string, string>  $server
 */
function remoteMcpCall(mixed $test, string $bearer, string $method, array $params = [], array $headers = [], array $server = []): TestResponse
{
    return $test->withServerVariables($server)->withHeaders([
        'Authorization' => $bearer,
        'Accept' => 'application/json, text/event-stream',
        'MCP-Protocol-Version' => '2026-07-28',
        'Mcp-Method' => $method,
        ...array_filter(['Mcp-Name' => $params['name'] ?? $params['uri'] ?? null]),
        ...$headers,
    ])->postJson('/mcp', [
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => $method,
        'params' => [...$params, '_meta' => [
            'io.modelcontextprotocol/protocolVersion' => '2026-07-28',
            'io.modelcontextprotocol/clientCapabilities' => (object) [],
        ]],
    ]);
}

/**
 * @param  array<string, mixed>  $arguments
 */
function remoteMcpTool(mixed $test, string $bearer, string $tool, array $arguments, array $server = []): TestResponse
{
    return remoteMcpCall($test, $bearer, 'tools/call', ['name' => $tool, 'arguments' => $arguments], server: $server);
}

beforeEach(function (): void {
    $this->organization = Organization::factory()->create();
    $this->owner = User::factory()->forOrganization($this->organization)->create();
});

it('does not register the endpoint while the flag is off', function (): void {
    expect(config('ai.mcp.remote_enabled'))->toBeFalse();

    [, $bearer] = apiBearer($this->organization, ['mcp:use', 'read:users'], $this->owner);

    remoteMcpCall($this, $bearer, 'tools/list')->assertNotFound();
});

describe('with the endpoint on', function (): void {
    beforeEach(fn () => enableRemoteMcp());

    it('refuses a request with no token', function (): void {
        $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])->assertUnauthorized();
    });

    it('refuses a token without the mcp:use ability', function (): void {
        [, $bearer] = apiBearer($this->organization, ['read:users'], $this->owner);

        remoteMcpCall($this, $bearer, 'tools/list')->assertForbidden();
    });

    it('refuses an address outside the token list and throttles repeated bad tokens', function (): void {
        [$token, $bearer] = apiBearer($this->organization, ['mcp:use', 'read:users'], $this->owner);
        $token->forceFill(['allowed_ip_ranges' => ['203.0.113.0/24']])->saveQuietly();

        remoteMcpCall($this, $bearer, 'tools/list', server: ['REMOTE_ADDR' => '198.51.100.9'])->assertForbidden();

        config()->set('api.failed_auth_per_minute', 1);
        resolve(Factory::class)->forgetGuards();

        remoteMcpCall($this, 'Bearer nope', 'tools/list')->assertUnauthorized();
        remoteMcpCall($this, $bearer, 'tools/list')->assertStatus(429);
    });

    it('refuses a token of a disabled user and accepts it again after enabling', function (): void {
        [$token, $bearer] = apiBearer($this->organization, ['mcp:use', 'read:users'], $this->owner);
        $admin = User::factory()->superAdmin()->create();

        resolve(DisableUser::class)->handle($admin, $this->owner);
        resolve(Factory::class)->forgetGuards();

        remoteMcpCall($this, $bearer, 'tools/list')->assertUnauthorized();
        expect($token->fresh()?->revoked_at)->toBeNull();

        resolve(EnableUser::class)->handle($admin, $this->owner);
        resolve(Factory::class)->forgetGuards();

        remoteMcpCall($this, $bearer, 'tools/list')->assertOk();
    });

    it('refuses a revoked token', function (): void {
        [$token, $bearer] = apiBearer($this->organization, ['mcp:use', 'read:users'], $this->owner);
        $token->forceFill(['revoked_at' => now()])->save();

        remoteMcpCall($this, $bearer, 'tools/list')->assertUnauthorized();
    });

    it('answers 404 when the request names another organization', function (): void {
        $other = Organization::factory()->create();
        [, $bearer] = apiBearer($this->organization, ['mcp:use', 'read:users'], $this->owner);

        remoteMcpCall($this, $bearer, 'tools/list', headers: ['X-Organization-Id' => $other->id])->assertNotFound();
    });

    it('refuses a token whose user is no longer an active member', function (): void {
        [, $bearer] = apiBearer($this->organization, ['mcp:use', 'read:organization-members'], $this->owner);
        $this->owner->memberships()->update(['status' => MembershipStatus::Suspended]);

        $reply = remoteMcpTool($this, $bearer, 'list-records', ['resource' => 'organization-members']);

        expect($reply->json('result.isError'))->toBeTrue()
            ->and($reply->getContent())->not->toContain($this->owner->email);
    });

    it('answers a prompt for a resource the token cannot read exactly like an unknown one, and lists no keys', function (): void {
        [, $bearer] = apiBearer($this->organization, ['mcp:use', 'read:organization-members'], $this->owner);

        foreach (['summarize-resource' => [], 'inspect-record' => ['id' => 'x']] as $prompt => $extra) {
            $hidden = remoteMcpCall($this, $bearer, 'prompts/get', ['name' => $prompt, 'arguments' => ['resource' => 'users', ...$extra]]);
            $unknown = remoteMcpCall($this, $bearer, 'prompts/get', ['name' => $prompt, 'arguments' => ['resource' => 'nope-xyz', ...$extra]]);

            expect($hidden->getContent())->toContain('Resource not found')
                ->and($hidden->getContent())->not->toContain('organization-members')
                ->and($unknown->getContent())->toContain('Resource not found')
                ->and($unknown->getContent())->not->toContain('organization-members');

            $allowed = remoteMcpCall($this, $bearer, 'prompts/get', ['name' => $prompt, 'arguments' => ['resource' => 'organization-members', ...$extra]]);

            expect($allowed->getContent())->toContain('list-records' === 'x' ? '' : 'organization-members');
        }
    });

    it('refuses a browser origin that is not the application', function (): void {
        [, $bearer] = apiBearer($this->organization, ['mcp:use'], $this->owner);

        remoteMcpCall($this, $bearer, 'tools/list', headers: ['Origin' => 'https://evil.example'])->assertForbidden();
        remoteMcpCall($this, $bearer, 'tools/list', headers: ['Origin' => 'http://localhost:9999'])->assertForbidden();
        remoteMcpCall($this, $bearer, 'tools/list', headers: ['Origin' => config('app.url')])->assertOk();
    });

    it('fails closed for a browser origin when the application url has no scheme and host', function (): void {
        config()->set('app.url', 'localhost');
        [, $bearer] = apiBearer($this->organization, ['mcp:use'], $this->owner);

        remoteMcpCall($this, $bearer, 'tools/list', headers: ['Origin' => 'http://localhost'])->assertForbidden();
    });

    it('lists the tools and scopes a tool call to the token organization', function (): void {
        $other = Organization::factory()->create();
        User::factory()->forOrganization($other)->create(['email' => 'elsewhere@example.com']);
        [, $bearer] = apiBearer($this->organization, ['mcp:use', 'read:organization-members'], $this->owner);

        $tools = remoteMcpCall($this, $bearer, 'tools/list')->assertOk();

        expect(array_column($tools->json('result.tools'), 'name'))->toBe(['list-records', 'show-record', 'propose-change', 'app-info']);

        $listed = remoteMcpTool($this, $bearer, 'list-records', ['resource' => 'organization-members'])->assertOk();

        expect($listed->json('result.isError') ?? false)->toBeFalse()
            ->and($listed->getContent())->toContain($this->owner->email)
            ->and($listed->getContent())->not->toContain('elsewhere@example.com');
    });

    it('answers a foreign record id as not found', function (): void {
        $other = Organization::factory()->create();
        $foreign = User::factory()->forOrganization($other)->create(['email' => 'elsewhere@example.com']);
        [, $bearer] = apiBearer($this->organization, ['mcp:use', 'read:organization-members'], $this->owner);

        $reply = remoteMcpTool($this, $bearer, 'show-record', ['resource' => 'organization-members', 'id' => $foreign->memberships()->first()->id]);

        expect($reply->getContent())->not->toContain('elsewhere@example.com');
    });

    it('binds the tools to the token read abilities', function (): void {
        [, $bearer] = apiBearer($this->organization, ['mcp:use', 'read:organizations'], $this->owner);

        $catalog = remoteMcpCall($this, $bearer, 'resources/read', ['uri' => 'starter://resources/catalog'])->assertOk();
        $keys = array_column(json_decode((string) $catalog->json('result.contents.0.text'), true)['resources'], 'key');

        expect($keys)->toBe(['organizations']);

        $hidden = remoteMcpTool($this, $bearer, 'list-records', ['resource' => 'organization-members']);

        expect($hidden->json('result.isError'))->toBeTrue()
            ->and($hidden->getContent())->toContain('Resource not found')
            ->and($hidden->getContent())->not->toContain($this->owner->email);

        $hiddenShow = remoteMcpTool($this, $bearer, 'show-record', ['resource' => 'organization-members', 'id' => 'x']);

        expect($hiddenShow->json('result.isError'))->toBeTrue();

        expect(remoteMcpTool($this, $bearer, 'list-records', ['resource' => 'organizations'])->json('result.isError') ?? false)->toBeFalse();
    });

    it('keeps writes propose-only', function (): void {
        [, $bearer] = apiBearer($this->organization, ['mcp:use', 'read:organizations'], $this->owner);

        $before = [User::query()->count(), $this->organization->memberships()->count()];

        $reply = remoteMcpTool($this, $bearer, 'propose-change', ['action' => 'invite-member', 'fields' => ['email' => 'new@example.com', 'role' => 'member']]);

        expect([User::query()->count(), $this->organization->memberships()->count()])->toBe($before)
            ->and($reply->getContent())->not->toContain('"consumed_at":"');
    });

    it('refuses tool calls while the platform kill switch is on', function (): void {
        [, $bearer] = apiBearer($this->organization, ['mcp:use', 'read:organization-members'], $this->owner);
        $admin = User::factory()->create();
        resolve(PlatformSettings::class)->set(PlatformSettingKey::AiKillSwitch, true, $admin);

        $reply = remoteMcpTool($this, $bearer, 'list-records', ['resource' => 'organization-members']);

        expect($reply->json('result.isError'))->toBeTrue()
            ->and($reply->getContent())->toContain('turned off')
            ->and($reply->getContent())->not->toContain($this->owner->email);
    });

    it('enforces the organization IP allowlist with no exemption', function (): void {
        [, $bearer] = apiBearer($this->organization, ['mcp:use', 'read:organization-members'], $this->owner);
        $this->organization->forceFill(['allowed_ip_ranges' => [['cidr' => '203.0.113.0/24', 'label' => null]]])->save();

        remoteMcpTool($this, $bearer, 'list-records', ['resource' => 'organization-members'], ['REMOTE_ADDR' => '198.51.100.9'])->assertForbidden();
        remoteMcpTool($this, $bearer, 'list-records', ['resource' => 'organization-members'], ['REMOTE_ADDR' => '203.0.113.7'])->assertOk();
    });

    it('logs and rate limits the request like the API', function (): void {
        [$token, $bearer] = apiBearer($this->organization, ['mcp:use'], $this->owner);

        $response = remoteMcpCall($this, $bearer, 'tools/list')->assertOk();

        expect($response->headers->get('X-RateLimit-Limit'))->not->toBeNull()
            ->and(ApiRequestLog::query()->where('api_token_id', $token->id)->where('path', 'mcp')->exists())->toBeTrue();
    });
});
