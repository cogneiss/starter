<?php

declare(strict_types=1);

use App\Actions\DiscoverJoinableOrganizations;
use App\Actions\JoinOrganizationByDomain;
use App\Actions\ResolveDomainJoinRole;
use App\Contracts\SeatGuard;
use App\Enums\DomainJoinMode;
use App\Enums\MembershipStatus;
use App\Models\Activity;
use App\Models\Organization;
use App\Models\OrganizationDomain;
use App\Models\OrganizationMembership;
use App\Models\User;
use App\Support\OrganizationContext;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

function domainJoinActor(User $user): TestCase
{
    test()->flushSession();
    auth()->forgetGuards();

    return test()->actingAs($user);
}

beforeEach(function (): void {
    $this->organization = Organization::factory()->create();
    $this->owner = User::factory()->forOrganization($this->organization)->create();
    $this->domain = OrganizationDomain::factory()->verified()->create([
        'organization_id' => $this->organization->id,
        'domain' => 'acme.com',
        'join_mode' => DomainJoinMode::Auto,
    ]);
    $this->person = User::factory()->create(['email' => 'ada@acme.com']);
});

function joinableFor(User $user): array
{
    return resolve(DiscoverJoinableOrganizations::class)->handle($user)->pluck('id')->all();
}

it('shows a verified-email person the organization name and logo, nothing else', function (): void {
    domainJoinActor($this->person)
        ->get(route('organization-join.index'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('organization-join/index')
            ->has('organizations', 1)
            ->where('organizations.0.name', $this->organization->name)
            ->where('organizations.0.joinMode', 'auto')
            ->where('organizations.0.pendingRequestId', null)
            ->missing('organizations.0.members')
            ->missing('organizations.0.memberCount'));
});

it('joins an existing account straight away through AddOrganizationMember with the default role', function (): void {
    domainJoinActor($this->person)
        ->post(route('organization-join.store'), ['domain_id' => $this->domain->id])
        ->assertRedirect(route('dashboard'));

    $membership = OrganizationMembership::query()
        ->where('organization_id', $this->organization->id)
        ->where('user_id', $this->person->id)
        ->sole();

    expect($membership->status)->toBe(MembershipStatus::Active);

    resolve(OrganizationContext::class)->runAs($this->organization, function (): void {
        expect($this->person->fresh()->hasRole('Member'))->toBeTrue();
    });

    expect(Activity::withoutOrganizationScope()->where('event', 'joined_by_domain')->where('organization_id', $this->organization->id)->exists())->toBeTrue();
});

it('assigns the role the domain names', function (): void {
    $this->domain->forceFill(['join_role' => 'Admin'])->save();

    domainJoinActor($this->person)->post(route('organization-join.store'), ['domain_id' => $this->domain->id]);

    resolve(OrganizationContext::class)->runAs($this->organization, function (): void {
        expect($this->person->fresh()->hasRole('Admin'))->toBeTrue();
    });
});

it('falls back to the default role when the named role is gone or protected', function (?string $role): void {
    $this->domain->forceFill(['join_role' => $role])->save();

    expect(resolve(ResolveDomainJoinRole::class)->handle($this->domain->fresh()))->toBe('Member');
})->with([null, 'Deleted role', 'Owner']);

it('never offers an organization to an unverified address', function (): void {
    $unverified = User::factory()->unverified()->create(['email' => 'bob@acme.com']);

    expect(joinableFor($unverified))->toBe([]);

    domainJoinActor($unverified)
        ->post(route('organization-join.store'), ['domain_id' => $this->domain->id])
        ->assertNotFound();

    expect(OrganizationMembership::query()->where('user_id', $unverified->id)->exists())->toBeFalse();
});

it('matches the domain exactly: no subdomain, no look-alike, case folded, IDN as punycode', function (string $email, bool $expected): void {
    $user = User::factory()->create(['email' => $email]);

    expect(joinableFor($user) !== [])->toBe($expected);
})->with([
    'same domain' => ['ada2@acme.com', true],
    'upper case' => ['ADA3@ACME.COM', true],
    'subdomain' => ['ada@mail.acme.com', false],
    'parent' => ['ada@com', false],
    'suffix trick' => ['ada@notacme.com', false],
    'cyrillic look-alike' => ['ada@аcme.com', false],
    'embedded' => ['ada@acme.com.evil.test', false],
]);

it('ignores unverified domains, domains without a join mode and host domains', function (): void {
    $this->domain->forceFill(['verified_at' => null])->save();
    expect(joinableFor($this->person))->toBe([]);

    $this->domain->forceFill(['verified_at' => now(), 'join_mode' => null])->save();
    expect(joinableFor($this->person))->toBe([]);

    $this->domain->forceFill(['join_mode' => DomainJoinMode::Auto, 'purpose' => 'host'])->save();
    expect(joinableFor($this->person))->toBe([]);
});

it('does not offer an organization the person already belongs to, so a suspension is never lifted', function (): void {
    OrganizationMembership::factory()->create([
        'organization_id' => $this->organization->id,
        'user_id' => $this->person->id,
        'status' => MembershipStatus::Suspended,
    ]);

    expect(joinableFor($this->person))->toBe([]);

    domainJoinActor($this->person)
        ->post(route('organization-join.store'), ['domain_id' => $this->domain->id])
        ->assertNotFound();

    expect(OrganizationMembership::query()->where('user_id', $this->person->id)->sole()->status)->toBe(MembershipStatus::Suspended);
});

it('refuses a domain id that does not exist or belongs to someone else', function (): void {
    $other = OrganizationDomain::factory()->verified()->create(['domain' => 'other.com', 'join_mode' => DomainJoinMode::Auto]);

    domainJoinActor($this->person)
        ->post(route('organization-join.store'), ['domain_id' => $other->id])
        ->assertNotFound();

    domainJoinActor($this->person)
        ->post(route('organization-join.store'), ['domain_id' => (string) fake()->uuid()])
        ->assertNotFound();

    domainJoinActor($this->person)
        ->post(route('organization-join.store'), ['domain_id' => 'nope'])
        ->assertSessionHasErrors('domain_id');
});

it('applies the seat limit to a domain join', function (): void {
    app()->instance(SeatGuard::class, new class implements SeatGuard
    {
        public function assertCanAdd(Organization $organization, int $adding = 1): void
        {
            throw ValidationException::withMessages(['seats' => 'full']);
        }

        public function usage(Organization $organization): null
        {
            return null;
        }
    });

    domainJoinActor($this->person)
        ->post(route('organization-join.store'), ['domain_id' => $this->domain->id])
        ->assertSessionHasErrors('seats');

    expect(OrganizationMembership::query()->where('user_id', $this->person->id)->exists())->toBeFalse();
});

it('refuses an automatic join on a domain set to request', function (): void {
    $this->domain->forceFill(['join_mode' => DomainJoinMode::Request])->save();

    $action = resolve(JoinOrganizationByDomain::class);

    expect(fn () => $action->handle($this->person, $this->domain))->toThrow(ValidationException::class);
});

it('lets a domain manager set the join mode and role, and clears the role when switched off', function (): void {
    domainJoinActor($this->owner)
        ->patch(route('organization-domain.update', $this->domain), ['join_mode' => 'request', 'join_role' => 'Admin'])
        ->assertRedirect(route('organization-domain.index'));

    expect($this->domain->fresh()->join_mode)->toBe(DomainJoinMode::Request)
        ->and($this->domain->fresh()->join_role)->toBe('Admin');

    domainJoinActor($this->owner)
        ->patch(route('organization-domain.update', $this->domain), ['join_mode' => null, 'join_role' => 'Admin']);

    expect($this->domain->fresh()->join_mode)->toBeNull()
        ->and($this->domain->fresh()->join_role)->toBeNull();
});

it('refuses the owner role, an unknown role and a host domain as join settings', function (array $payload, string $field): void {
    domainJoinActor($this->owner)
        ->patch(route('organization-domain.update', $this->domain), $payload)
        ->assertSessionHasErrors($field);

    expect($this->domain->fresh()->join_role)->toBeNull();
})->with([
    'owner role' => [['join_mode' => 'auto', 'join_role' => 'Owner'], 'join_role'],
    'unknown role' => [['join_mode' => 'auto', 'join_role' => 'Nope'], 'join_role'],
    'bad mode' => [['join_mode' => 'sometimes'], 'join_mode'],
]);

it('refuses join settings on a host domain', function (): void {
    $host = OrganizationDomain::factory()->host()->verified()->create(['organization_id' => $this->organization->id]);

    domainJoinActor($this->owner)
        ->patch(route('organization-domain.update', $host), ['join_mode' => 'auto'])
        ->assertSessionHasErrors('join_mode');
});

it('keeps join settings behind domains.manage and the organization', function (): void {
    $member = User::factory()->forOrganization($this->organization, 'Member')->create();

    domainJoinActor($member)
        ->patch(route('organization-domain.update', $this->domain), ['join_mode' => 'auto'])
        ->assertForbidden();

    $foreign = OrganizationDomain::factory()->create();

    domainJoinActor($this->owner)
        ->patch(route('organization-domain.update', $foreign), ['join_mode' => 'auto'])
        ->assertNotFound();
});

it('lists the domain join fields and the assignable roles on the domains page', function (): void {
    domainJoinActor($this->owner)
        ->get(route('organization-domain.index'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('domains.0.joinMode', 'auto')
            ->where('roles', fn ($roles): bool => collect($roles)->contains('Member') && collect($roles)->doesntContain('Owner')));
});

it('serves the joinable flag from the cache and clears it once the person joins', function (): void {
    $discover = resolve(DiscoverJoinableOrganizations::class);

    expect($discover->offersAny($this->person))->toBeTrue();

    $this->domain->forceFill(['join_mode' => null])->save();

    expect($discover->offersAny($this->person))->toBeTrue();

    $this->domain->forceFill(['join_mode' => DomainJoinMode::Auto])->save();

    domainJoinActor($this->person)
        ->post(route('organization-join.store'), ['domain_id' => $this->domain->id])
        ->assertSessionHasNoErrors();

    expect($discover->offersAny($this->person))->toBeFalse();
});
