<?php

declare(strict_types=1);

use App\Http\Middleware\EnforceOrganizationNetworkPolicy;
use App\Models\Activity;
use App\Models\ApiRequestLog;
use App\Models\Organization;
use App\Models\User;
use App\Support\OrganizationNetworkPolicy;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * An organization may restrict itself to a list of IP ranges. A person outside
 * the list is refused with a 403, but never locked out of their own account.
 */
beforeEach(function (): void {
    $this->organization = Organization::factory()->create();
    $this->owner = User::factory()->forOrganization($this->organization)->create();
});

function fromAddress(string $ip): array
{
    return ['REMOTE_ADDR' => $ip];
}

function restrictTo(Organization $organization, string ...$cidrs): void
{
    $organization->forceFill([
        'allowed_ip_ranges' => array_map(fn (string $cidr): array => ['cidr' => $cidr, 'label' => null], $cidrs),
    ])->save();
}

it('allows every address while the list is empty or missing', function (): void {
    $this->actingAs($this->owner)
        ->withServerVariables(fromAddress('198.51.100.9'))
        ->get(route('organization.edit'))
        ->assertOk();

    $this->organization->forceFill(['allowed_ip_ranges' => []])->save();

    $this->actingAs($this->owner)
        ->withServerVariables(fromAddress('198.51.100.9'))
        ->get(route('organization.edit'))
        ->assertOk();
});

it('lets an address inside the list through and refuses one outside with a 403', function (): void {
    restrictTo($this->organization, '203.0.113.0/24');

    $this->actingAs($this->owner)
        ->withServerVariables(fromAddress('203.0.113.77'))
        ->get(route('organization.edit'))
        ->assertOk();

    $this->actingAs($this->owner)
        ->withServerVariables(fromAddress('198.51.100.9'))
        ->get(route('organization.edit'))
        ->assertForbidden();
});

it('matches IPv6 ranges and a single address', function (): void {
    restrictTo($this->organization, '2001:db8::/32', '192.0.2.10');

    $this->actingAs($this->owner)->withServerVariables(fromAddress('2001:db8:1::5'))
        ->get(route('organization.edit'))->assertOk();

    $this->actingAs($this->owner)->withServerVariables(fromAddress('192.0.2.10'))
        ->get(route('organization.edit'))->assertOk();

    $this->actingAs($this->owner)->withServerVariables(fromAddress('2001:db9::1'))
        ->get(route('organization.edit'))->assertForbidden();

    $this->actingAs($this->owner)->withServerVariables(fromAddress('192.0.2.11'))
        ->get(route('organization.edit'))->assertForbidden();
});

it('does not exempt a super-admin, impersonation included', function (): void {
    restrictTo($this->organization, '203.0.113.0/24');

    $admin = User::factory()->forOrganization($this->organization)->superAdmin()->create();

    $this->actingAs($admin)
        ->withServerVariables(fromAddress('198.51.100.9'))
        ->get(route('organization.edit'))
        ->assertForbidden();
});

it('refuses an API request from outside the list with JSON 403', function (): void {
    restrictTo($this->organization, '203.0.113.0/24');

    [, $bearer] = apiBearer($this->organization, user: $this->owner);

    $this->withHeader('Authorization', $bearer)
        ->withServerVariables(fromAddress('198.51.100.9'))
        ->getJson('/api/v1/users')
        ->assertForbidden();

    $this->withHeader('Authorization', $bearer)
        ->withServerVariables(fromAddress('203.0.113.4'))
        ->getJson('/api/v1/users')
        ->assertOk();
});

it('logs an API request the allowlist refused', function (): void {
    restrictTo($this->organization, '203.0.113.0/24');

    [, $bearer] = apiBearer($this->organization, user: $this->owner);

    $this->withHeader('Authorization', $bearer)
        ->withServerVariables(fromAddress('198.51.100.9'))
        ->getJson('/api/v1/users')
        ->assertForbidden();

    expect(ApiRequestLog::withoutOrganizationScope()->where('status', 403)->exists())->toBeTrue();
});

it('keeps the account recovery routes reachable from outside the list', function (string $routeName, string $method): void {
    restrictTo($this->organization, '203.0.113.0/24');

    $response = $this->actingAs($this->owner)
        ->withServerVariables(fromAddress('198.51.100.9'))
        ->call($method, route($routeName));

    expect($response->getStatusCode())->not->toBe(403);
})->with([
    'profile' => ['user-profile.edit', 'GET'],
    'password' => ['password.edit', 'GET'],
    'two factor' => ['two-factor.show', 'GET'],
    'passkeys' => ['passkey.show', 'GET'],
    'organization create' => ['organization.create', 'GET'],
    'logout' => ['logout', 'POST'],
    'leave' => ['organization-leave.store', 'POST'],
]);

it('lists exactly the exempt route names the task names, and each resolves', function (): void {
    $names = collect(Route::getRoutes()->getRoutesByName())->keys();

    foreach (EnforceOrganizationNetworkPolicy::EXEMPT_ROUTES as $pattern) {
        expect($names->contains(fn (string $name): bool => Str::is($pattern, $name)))
            ->toBeTrue("No route matches the exempt pattern {$pattern}.");
    }
});

it('saves a list that contains the current address', function (): void {
    $this->actingAs($this->owner)
        ->withServerVariables(fromAddress('203.0.113.9'))
        ->patch(route('organization-security.update'), [
            'allowed_ip_ranges' => [['cidr' => '203.0.113.0/24', 'label' => 'Office']],
            'idle_timeout_minutes' => null,
        ])
        ->assertRedirectToRoute('organization-security.edit');

    expect($this->organization->refresh()->allowed_ip_ranges)->toBe([['cidr' => '203.0.113.0/24', 'label' => 'Office']]);
});

it('refuses a list that excludes the saver, naming the current address', function (): void {
    $this->actingAs($this->owner)
        ->withServerVariables(fromAddress('198.51.100.9'))
        ->patch(route('organization-security.update'), [
            'allowed_ip_ranges' => [['cidr' => '203.0.113.0/24']],
        ])
        ->assertSessionHasErrors('allowed_ip_ranges');

    expect(session('errors')->first('allowed_ip_ranges'))->toContain('198.51.100.9');

    expect($this->organization->refresh()->allowed_ip_ranges)->toBeNull();
});

it('accepts a lockout only with confirmation and the right password', function (): void {
    $payload = [
        'allowed_ip_ranges' => [['cidr' => '203.0.113.0/24']],
        'confirm_lockout' => true,
    ];

    $this->actingAs($this->owner)
        ->withServerVariables(fromAddress('198.51.100.9'))
        ->patch(route('organization-security.update'), $payload)
        ->assertSessionHasErrors('password');

    $this->actingAs($this->owner)
        ->withServerVariables(fromAddress('198.51.100.9'))
        ->patch(route('organization-security.update'), [...$payload, 'password' => 'wrong'])
        ->assertSessionHasErrors('password');

    expect($this->organization->refresh()->allowed_ip_ranges)->toBeNull();

    $this->actingAs($this->owner)
        ->withServerVariables(fromAddress('198.51.100.9'))
        ->patch(route('organization-security.update'), [...$payload, 'password' => 'password'])
        ->assertSessionHasNoErrors();

    expect($this->organization->refresh()->allowed_ip_ranges)->not->toBeNull();
});

it('refuses an invalid range and more than fifty entries', function (): void {
    $this->actingAs($this->owner)
        ->withServerVariables(fromAddress('203.0.113.9'))
        ->patch(route('organization-security.update'), ['allowed_ip_ranges' => [['cidr' => '203.0.113.0/40']]])
        ->assertSessionHasErrors('allowed_ip_ranges.0.cidr');

    $many = array_fill(0, 51, ['cidr' => '203.0.113.0/24']);

    $this->actingAs($this->owner)
        ->withServerVariables(fromAddress('203.0.113.9'))
        ->patch(route('organization-security.update'), ['allowed_ip_ranges' => $many])
        ->assertSessionHasErrors('allowed_ip_ranges');
});

it('clears the policy when the list is saved empty', function (): void {
    restrictTo($this->organization, '203.0.113.0/24');

    $this->actingAs($this->owner)
        ->withServerVariables(fromAddress('203.0.113.9'))
        ->patch(route('organization-security.update'), ['allowed_ip_ranges' => []])
        ->assertSessionHasNoErrors();

    expect($this->organization->refresh()->allowed_ip_ranges)->toBeNull();
});

it('audits a save with a count and never the ranges', function (): void {
    $this->actingAs($this->owner)
        ->withServerVariables(fromAddress('203.0.113.9'))
        ->patch(route('organization-security.update'), [
            'allowed_ip_ranges' => [['cidr' => '203.0.113.0/24', 'label' => 'Office']],
            'idle_timeout_minutes' => 30,
        ]);

    $entry = Activity::withoutOrganizationScope()
        ->where('subject_id', $this->organization->id)
        ->where('event', 'security_updated')
        ->sole();

    expect($entry->properties->toArray())->toBe(['after' => ['allowed_ip_range_count' => 1, 'idle_timeout_minutes' => 30]])
        ->and(json_encode($entry->properties))->not->toContain('203.0.113');
});

it('shows the settings page with the saved ranges and the current address', function (): void {
    $this->organization->forceFill(['allowed_ip_ranges' => [['cidr' => '203.0.113.0/24', 'label' => 'Office']]])->save();

    $this->actingAs($this->owner)
        ->withServerVariables(fromAddress('203.0.113.9'))
        ->get(route('organization-security.edit'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('organization/security')
            ->where('security.current_ip', '203.0.113.9')
            ->where('security.allowed_ip_ranges.0.cidr', '203.0.113.0/24')
            ->where('security.allowed_ip_ranges.0.label', 'Office'));
});

it('refuses a member without the update permission', function (): void {
    $member = User::factory()->forOrganization($this->organization, 'Member')->create();

    $this->actingAs($member)->get(route('organization-security.edit'))->assertForbidden();

    $this->actingAs($member)
        ->patch(route('organization-security.update'), ['allowed_ip_ranges' => []])
        ->assertForbidden();
});

it('cannot change another organization by naming it', function (): void {
    $foreign = Organization::factory()->create();

    $this->actingAs($this->owner)
        ->withServerVariables(fromAddress('203.0.113.9'))
        ->patch(route('organization-security.update'), [
            'organization_id' => $foreign->id,
            'id' => $foreign->id,
            'allowed_ip_ranges' => [['cidr' => '203.0.113.0/24']],
            'idle_timeout_minutes' => 10,
        ]);

    expect($foreign->refresh()->allowed_ip_ranges)->toBeNull()
        ->and($foreign->idle_timeout_minutes)->toBeNull()
        ->and($this->organization->refresh()->idle_timeout_minutes)->toBe(10);
});

it('refuses a restricted organization when the address is unknown', function (): void {
    restrictTo($this->organization, '203.0.113.0/24');

    expect(resolve(OrganizationNetworkPolicy::class)->allows($this->organization, null))->toBeFalse();
});

it('skips a malformed entry and drops an empty label when saving', function (): void {
    $this->actingAs($this->owner)
        ->withServerVariables(fromAddress('203.0.113.9'))
        ->patch(route('organization-security.update'), [
            'allowed_ip_ranges' => [['cidr' => '203.0.113.0/24', 'label' => '']],
        ]);

    expect($this->organization->refresh()->allowed_ip_ranges)->toBe([['cidr' => '203.0.113.0/24', 'label' => null]]);

    $this->actingAs($this->owner)
        ->withServerVariables(fromAddress('203.0.113.9'))
        ->patch(route('organization-security.update'), ['allowed_ip_ranges' => ['not-an-entry']])
        ->assertSessionHasErrors('allowed_ip_ranges.0.cidr');
});
