<?php

declare(strict_types=1);

use App\Auth\Resolvers\DomainOrganizationResolver;
use App\Enums\DomainJoinMode;
use App\Models\FeatureOverride;
use App\Models\Organization;
use App\Models\OrganizationDomain;
use App\Models\Role;
use App\Models\User;
use Illuminate\Contracts\Auth\Factory;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Laravel\Pennant\Feature;

function gatePlan(string ...$features): void
{
    config()->set('billing.plans.free.features', array_fill_keys($features, false));
}

beforeEach(function (): void {
    Storage::fake('public');
    Storage::fake('temp-uploads');
    Cache::flush();

    $this->organization = Organization::factory()->create();
    $this->owner = User::factory()->forOrganization($this->organization)->create();
});

it('refuses a new custom role but keeps the existing ones editable', function (): void {
    $role = Role::query()->create(['name' => 'Keeper', 'guard_name' => 'web', 'organization_id' => $this->organization->id]);
    gatePlan('custom-roles');

    $this->actingAs($this->owner)->get(route('organization-role.create'))->assertNotFound();
    $this->actingAs($this->owner)->post(route('organization-role.store'), ['name' => 'New', 'permissions' => []])->assertNotFound();
    $this->actingAs($this->owner)->get(route('organization-role.edit', $role->id))->assertOk();
    $this->actingAs($this->owner)->get(route('organization-role.index'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('planGated', true)->where('canCreate', false));
});

it('lets an override grant what the plan lacks', function (): void {
    gatePlan('custom-roles');
    FeatureOverride::factory()->create(['organization_id' => $this->organization->id, 'feature' => 'custom-roles', 'value' => true]);

    $this->actingAs($this->owner)->post(route('organization-role.store'), ['name' => 'Granted', 'permissions' => []])->assertRedirect();
});

it('refuses host claims without custom domains and email claims without domain join', function (): void {
    gatePlan('custom-domains', 'domain-join');

    $this->actingAs($this->owner)->post(route('organization-domain.store'), ['domain' => 'app.acme.com', 'purpose' => 'host'])->assertNotFound();
    $this->actingAs($this->owner)->post(route('organization-domain.store'), ['domain' => 'acme.com', 'purpose' => 'email'])->assertNotFound();
    $this->actingAs($this->owner)->get(route('organization-domain.index'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('planGates.customDomains', true)->where('planGates.domainJoin', true));
});

it('turns a join mode off but not on after a downgrade', function (): void {
    $domain = OrganizationDomain::factory()->verified()->create(['organization_id' => $this->organization->id, 'domain' => 'acme.com', 'join_mode' => DomainJoinMode::Auto]);
    gatePlan('domain-join');

    $this->actingAs($this->owner)->patch(route('organization-domain.update', $domain->id), ['join_mode' => 'request'])->assertNotFound();
    $this->actingAs($this->owner)->patch(route('organization-domain.update', $domain->id), ['join_mode' => null])->assertRedirect();

    expect($domain->refresh()->join_mode)->toBeNull();
});

it('stops offering domain join to people and flags the access request screen', function (): void {
    OrganizationDomain::factory()->verified()->create(['organization_id' => $this->organization->id, 'domain' => 'acme.com', 'join_mode' => DomainJoinMode::Auto]);
    $person = User::factory()->create(['email' => 'ada@acme.com']);
    $domain = OrganizationDomain::withoutOrganizationScope()->sole();
    gatePlan('domain-join');

    $this->actingAs($person)->get(route('organization-join.index'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->has('organizations', 0));
    $this->actingAs($person)->post(route('organization-join.store'), ['domain_id' => $domain->id])->assertNotFound();

    $this->flushSession();
    resolve(Factory::class)->forgetGuards();

    $this->actingAs($this->owner)->get(route('organization-access-request.index'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('planGated', true));
});

it('stops answering on a custom host when the plan lacks custom domains', function (): void {
    config()->set('app.url', 'http://starter.test');
    config()->set('organizations.apex_hosts', []);
    OrganizationDomain::factory()->host()->verified()->create(['organization_id' => $this->organization->id, 'domain' => 'app.acme.com']);
    $request = Request::create('http://app.acme.com/');
    $request->setUserResolver(fn (): User => $this->owner);

    expect(new DomainOrganizationResolver()->resolve($request)?->id)->toBe($this->organization->id);

    gatePlan('custom-domains');
    Feature::flushCache();

    expect(new DomainOrganizationResolver()->resolve($request))->toBeNull();
});

it('refuses an avatar upload without the media library', function (): void {
    gatePlan('media-library');

    $this->actingAs($this->owner)->post(route('member-avatar.store'), ['avatar' => UploadedFile::fake()->image('me.png', 200, 200)])->assertNotFound();
    $this->actingAs($this->owner)->get(route('user-profile.edit'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('avatarPlanGated', true));
});

it('answers the write API with plan_feature_unavailable', function (): void {
    [, $bearer] = apiBearer($this->organization, ['read:organization-invitations', 'write:organization-invitations'], $this->owner);
    gatePlan('write-api');

    resolve(Factory::class)->forgetGuards();

    $this->withHeaders(['Authorization' => $bearer, 'Idempotency-Key' => (string) Str::uuid()])
        ->postJson('/api/v1/organization-invitations', ['email' => 'new@example.com', 'role' => 'Member'])
        ->assertForbidden()
        ->assertJsonPath('code', 'plan_feature_unavailable');
});

it('rewrites the domain join role when a role is renamed', function (): void {
    $role = Role::query()->create(['name' => 'Joiner', 'guard_name' => 'web', 'organization_id' => $this->organization->id]);
    $domain = OrganizationDomain::factory()->verified()->create(['organization_id' => $this->organization->id, 'domain' => 'acme.com', 'join_mode' => DomainJoinMode::Auto, 'join_role' => 'Joiner']);

    $this->actingAs($this->owner)->patch(route('organization-role.update', $role->id), ['name' => 'Joined', 'permissions' => []])->assertRedirect();

    expect($domain->refresh()->join_role)->toBe('Joined');
});
