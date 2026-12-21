<?php

declare(strict_types=1);

use App\Actions\CreateOrganizationRole;
use App\Contracts\SeatGuard;
use App\Exceptions\SeatLimitReached;
use App\Models\Activity;
use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\User;
use App\Support\OrganizationContext;
use Illuminate\Contracts\Auth\Factory;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * The write API on organization invitations: the first WritableResource. Each
 * case names one rule of the order the controller answers in.
 */
beforeEach(function (): void {
    Notification::fake();

    $this->organization = Organization::factory()->create();
    $this->owner = User::factory()->forOrganization($this->organization)->create();

    [$this->token, $this->bearer] = apiBearer(
        $this->organization,
        ['read:organization-invitations', 'write:organization-invitations'],
        $this->owner,
    );
});

function writeApi(string $bearer, string $method, string $uri, array $body = [], array $headers = [])
{
    // Sanctum's guard caches the user it resolved, so a second bearer needs a fresh guard.
    resolve(Factory::class)->forgetGuards();
    test()->flushHeaders();

    // A POST must carry a key; each call gets its own unless the test names one.
    $key = $method === 'post' ? ['Idempotency-Key' => (string) Str::uuid()] : [];

    return test()->withHeaders(['Authorization' => $bearer, ...$key, ...$headers])->{$method.'Json'}($uri, $body);
}

function limitedActor(Organization $organization, array $permissions): User
{
    $owner = User::query()->whereHas('memberships', fn ($query) => $query->where('organization_id', $organization->id))->firstOrFail();

    $role = resolve(CreateOrganizationRole::class)->handle($organization, $owner, 'Inviter '.fake()->unique()->word(), $permissions);

    $user = User::factory()->forOrganization($organization, 'Member')->create();

    resolve(OrganizationContext::class)->runAs($organization, fn () => $user->syncRoles([$role]));

    return $user;
}

it('creates an invitation and answers with the resource data', function (): void {
    $response = writeApi($this->bearer, 'post', '/api/v1/organization-invitations', [
        'email' => 'new@example.com',
        'role' => 'Member',
    ])->assertCreated()
        ->assertJsonPath('email', 'new@example.com')
        ->assertJsonPath('role', 'Member')
        ->assertJsonMissingPath('token')
        ->assertJsonMissingPath('invited_by');

    expect($response->content())->not->toContain('"token"');

    $invitation = OrganizationInvitation::query()->where('email', 'new@example.com')->sole();

    expect($invitation->organization_id)->toBe($this->organization->id)
        ->and($invitation->invited_by_user_id)->toBe($this->owner->id);
});

it('stamps the audit entry with via api and the token id, never the token', function (): void {
    writeApi($this->bearer, 'post', '/api/v1/organization-invitations', [
        'email' => 'audited@example.com',
        'role' => 'Member',
    ])->assertCreated();

    $activity = Activity::query()->where('description', 'created OrganizationInvitation')->latest()->firstOrFail();

    expect($activity->properties->get('via'))->toBe('api')
        ->and($activity->properties->get('token_id'))->toBe($this->token->id)
        ->and(json_encode($activity->properties))->not->toContain($this->token->token);
});

it('changes the role of a pending invitation', function (): void {
    $invitation = OrganizationInvitation::factory()->create(['organization_id' => $this->organization->id]);

    writeApi($this->bearer, 'patch', '/api/v1/organization-invitations/'.$invitation->id, ['role' => 'Owner'])
        ->assertOk()
        ->assertJsonPath('role', 'Owner');

    expect($invitation->refresh()->role)->toBe('Owner');
});

it('refuses a role change on an accepted invitation', function (): void {
    $invitation = OrganizationInvitation::factory()->accepted()->create(['organization_id' => $this->organization->id]);

    writeApi($this->bearer, 'patch', '/api/v1/organization-invitations/'.$invitation->id, ['role' => 'Owner'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['role']);
});

it('ignores every key the update rules do not name', function (): void {
    $invitation = OrganizationInvitation::factory()->create(['organization_id' => $this->organization->id, 'email' => 'fixed@example.com']);

    writeApi($this->bearer, 'patch', '/api/v1/organization-invitations/'.$invitation->id, [
        'role' => 'Member',
        'email' => 'moved@example.com',
        'token' => 'known',
        'accepted_at' => now()->toDateTimeString(),
    ])->assertOk();

    $invitation->refresh();

    expect($invitation->email)->toBe('fixed@example.com')
        ->and($invitation->token)->not->toBe('known')
        ->and($invitation->accepted_at)->toBeNull();
});

it('refuses a body that names another organization', function (): void {
    $foreign = Organization::factory()->create();

    writeApi($this->bearer, 'post', '/api/v1/organization-invitations', [
        'email' => 'scoped@example.com',
        'role' => 'Member',
        'organization_id' => $foreign->id,
    ])->assertNotFound();

    expect(OrganizationInvitation::query()->withoutGlobalScopes()->where('email', 'scoped@example.com')->exists())->toBeFalse();
});

it('revokes an invitation', function (): void {
    $invitation = OrganizationInvitation::factory()->create(['organization_id' => $this->organization->id]);

    writeApi($this->bearer, 'delete', '/api/v1/organization-invitations/'.$invitation->id)->assertNoContent();

    expect(OrganizationInvitation::query()->whereKey($invitation->id)->exists())->toBeFalse();
});

it('answers 422 in the validation shape', function (): void {
    writeApi($this->bearer, 'post', '/api/v1/organization-invitations', ['email' => 'nope', 'role' => ''])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['email', 'role'])
        ->assertHeader('Content-Type', 'application/json');
});

it('refuses a role that does not exist', function (): void {
    writeApi($this->bearer, 'post', '/api/v1/organization-invitations', ['email' => 'x@example.com', 'role' => 'Ghost'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['role']);
});

it('404s an unknown key before it looks at abilities', function (): void {
    [, $bare] = apiBearer($this->organization, [], $this->owner);

    writeApi($bare, 'post', '/api/v1/no-such-thing', ['a' => 1])->assertNotFound();
});

it('405s a resource that is not writable, whatever the token holds', function (): void {
    [, $bearer] = apiBearer($this->organization, ['read:users', 'write:users'], $this->owner);

    writeApi($bearer, 'post', '/api/v1/users', ['name' => 'x'])->assertStatus(405);
    writeApi($bearer, 'patch', '/api/v1/users/'.$this->owner->id, ['name' => 'x'])->assertStatus(405);
    writeApi($bearer, 'delete', '/api/v1/users/'.$this->owner->id)->assertStatus(405);
});

it('keeps put and a post to a record unrouted', function (): void {
    $invitation = OrganizationInvitation::factory()->create(['organization_id' => $this->organization->id]);
    $uri = '/api/v1/organization-invitations/'.$invitation->id;

    writeApi($this->bearer, 'put', $uri, ['role' => 'Owner'])->assertStatus(405);
    writeApi($this->bearer, 'post', $uri, ['role' => 'Owner'])->assertStatus(405);
});

it('does not let a read ability write, or a write ability read', function (): void {
    [, $readOnly] = apiBearer($this->organization, ['read:organization-invitations'], $this->owner);
    [, $writeOnly] = apiBearer($this->organization, ['write:organization-invitations'], $this->owner);
    $invitation = OrganizationInvitation::factory()->create(['organization_id' => $this->organization->id]);

    writeApi($readOnly, 'post', '/api/v1/organization-invitations', ['email' => 'a@example.com', 'role' => 'Member'])->assertForbidden();
    writeApi($readOnly, 'patch', '/api/v1/organization-invitations/'.$invitation->id, ['role' => 'Member'])->assertForbidden();
    writeApi($readOnly, 'delete', '/api/v1/organization-invitations/'.$invitation->id)->assertForbidden();

    writeApi($writeOnly, 'get', '/api/v1/organization-invitations')->assertForbidden();

    expect(OrganizationInvitation::query()->where('email', 'a@example.com')->exists())->toBeFalse();
});

it('answers a foreign id with 404, not 403', function (): void {
    $foreign = Organization::factory()->create();
    $theirs = OrganizationInvitation::factory()->create(['organization_id' => $foreign->id]);

    writeApi($this->bearer, 'patch', '/api/v1/organization-invitations/'.$theirs->id, ['role' => 'Member'])->assertNotFound();
    writeApi($this->bearer, 'delete', '/api/v1/organization-invitations/'.$theirs->id)->assertNotFound();

    expect(OrganizationInvitation::query()->withoutGlobalScopes()->whereKey($theirs->id)->exists())->toBeTrue();
});

it('checks the policy of the token user, so a member without the permission gets 403', function (): void {
    $viewer = limitedActor($this->organization, ['members.view']);
    [, $bearer] = apiBearer($this->organization, ['write:organization-invitations'], $viewer);
    $invitation = OrganizationInvitation::factory()->create(['organization_id' => $this->organization->id]);

    writeApi($bearer, 'post', '/api/v1/organization-invitations', ['email' => 'a@example.com', 'role' => 'Member'])->assertForbidden();
    writeApi($bearer, 'patch', '/api/v1/organization-invitations/'.$invitation->id, ['role' => 'Member'])->assertForbidden();
    writeApi($bearer, 'delete', '/api/v1/organization-invitations/'.$invitation->id)->assertForbidden();
});

it('refuses to invite into a role above the token user', function (): void {
    $inviter = limitedActor($this->organization, ['members.view', 'members.invite']);
    [, $bearer] = apiBearer($this->organization, ['write:organization-invitations'], $inviter);
    $invitation = OrganizationInvitation::factory()->create(['organization_id' => $this->organization->id, 'role' => 'Member']);

    writeApi($bearer, 'post', '/api/v1/organization-invitations', ['email' => 'up@example.com', 'role' => 'Owner'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['role']);

    writeApi($bearer, 'patch', '/api/v1/organization-invitations/'.$invitation->id, ['role' => 'Owner'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['role']);

    expect(OrganizationInvitation::query()->where('email', 'up@example.com')->exists())->toBeFalse()
        ->and($invitation->refresh()->role)->toBe('Member');
});

it('refuses with a stable code when the organization has no seat', function (): void {
    app()->bind(SeatGuard::class, fn (): SeatGuard => new class implements SeatGuard
    {
        public function assertCanAdd(Organization $organization, int $adding = 1): void
        {
            throw SeatLimitReached::forSeats();
        }

        public function usage(Organization $organization): null
        {
            return null;
        }
    });

    writeApi($this->bearer, 'post', '/api/v1/organization-invitations', ['email' => 'full@example.com', 'role' => 'Member'])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'seat_limit_reached')
        ->assertJsonValidationErrors(['seats']);

    expect(OrganizationInvitation::query()->where('email', 'full@example.com')->exists())->toBeFalse();
});

it('replays a retried write instead of running it twice', function (): void {
    $body = ['email' => 'once@example.com', 'role' => 'Member'];

    $first = writeApi($this->bearer, 'post', '/api/v1/organization-invitations', $body, ['Idempotency-Key' => 'k-1'])->assertCreated();
    $second = writeApi($this->bearer, 'post', '/api/v1/organization-invitations', $body, ['Idempotency-Key' => 'k-1'])
        ->assertCreated()
        ->assertHeader('Idempotency-Replayed', 'true');

    expect($second->json())->toBe($first->json())
        ->and(OrganizationInvitation::query()->where('email', 'once@example.com')->count())->toBe(1);
});

it('does not replay a key across tokens', function (): void {
    [, $other] = apiBearer($this->organization, ['write:organization-invitations'], $this->owner);
    $body = ['email' => 'cross@example.com', 'role' => 'Member'];

    writeApi($this->bearer, 'post', '/api/v1/organization-invitations', $body, ['Idempotency-Key' => 'shared'])->assertCreated();

    writeApi($other, 'post', '/api/v1/organization-invitations', $body, ['Idempotency-Key' => 'shared'])
        ->assertCreated()
        ->assertHeaderMissing('Idempotency-Replayed');
});

it('still applies the rate tier to writes', function (): void {
    config()->set('api.rate_tiers.tiers.standard', ['per_token' => 1, 'per_organization' => 1]);

    writeApi($this->bearer, 'post', '/api/v1/organization-invitations', ['email' => 'r1@example.com', 'role' => 'Member'])->assertCreated();
    writeApi($this->bearer, 'post', '/api/v1/organization-invitations', ['email' => 'r2@example.com', 'role' => 'Member'])
        ->assertStatus(429)
        ->assertHeader('Retry-After');
});

it('embeds the inviter only when include names it', function (): void {
    $invitation = OrganizationInvitation::factory()->create([
        'organization_id' => $this->organization->id,
        'invited_by_user_id' => $this->owner->id,
    ]);

    writeApi($this->bearer, 'get', '/api/v1/organization-invitations/'.$invitation->id)->assertJsonMissingPath('invited_by');

    writeApi($this->bearer, 'get', '/api/v1/organization-invitations/'.$invitation->id.'?include=invitedBy')
        ->assertOk()
        ->assertJsonPath('invited_by', $this->owner->name);

    writeApi($this->bearer, 'get', '/api/v1/organization-invitations/'.$invitation->id.'?include=organization,token')
        ->assertOk()
        ->assertJsonMissingPath('invited_by');

    writeApi($this->bearer, 'get', '/api/v1/organization-invitations?include=invitedBy')
        ->assertOk()
        ->assertJsonPath('rows.0.invited_by', $this->owner->name);
});

it('lists write abilities in the catalogue', function (): void {
    $resources = collect(writeApi($this->bearer, 'get', '/api/v1')->assertOk()->json('resources'))->keyBy('key');

    expect($resources['organization-invitations']['write_ability'])->toBe('write:organization-invitations')
        ->and($resources['organization-invitations']['includes'])->toBe(['invitedBy'])
        ->and($resources['users']['write_ability'])->toBeNull();
});
