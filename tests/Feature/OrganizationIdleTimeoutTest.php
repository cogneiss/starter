<?php

declare(strict_types=1);

use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\Date;
use Inertia\Inertia;

/**
 * Idle members are signed out of the web app after the organization's minutes.
 */
beforeEach(function (): void {
    $this->organization = Organization::factory()->create(['idle_timeout_minutes' => 10]);
    $this->owner = User::factory()->forOrganization($this->organization)->create();
});

afterEach(function (): void {
    Date::setTestNow();
});

it('keeps a member who stays active', function (): void {
    $this->freezeTime();

    $this->actingAs($this->owner)->get(route('organization.edit'))->assertOk();

    $this->travel(9)->minutes();

    $this->get(route('organization.edit'))->assertOk();

    $this->travel(9)->minutes();

    $this->get(route('organization.edit'))->assertOk();

    $this->assertAuthenticated();
});

it('signs a member out after the idle minutes and sends them to login', function (): void {
    $this->freezeTime();

    $this->actingAs($this->owner)->get(route('organization.edit'))->assertOk();

    $this->travel(11)->minutes();

    $this->get(route('organization.edit'))
        ->assertRedirectToRoute('login')
        ->assertSessionHas('status');

    $this->assertGuest();
});

it('does not count an Inertia partial reload as activity, yet still blocks it once idle', function (): void {
    $this->freezeTime();

    $this->actingAs($this->owner)->get(route('organization.edit'))->assertOk();

    $partial = [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) Inertia::getVersion(),
        'X-Inertia-Partial-Component' => 'organization/edit',
        'X-Inertia-Partial-Data' => 'notifications',
    ];

    $this->travel(9)->minutes();

    $this->withHeaders($partial)->get(route('organization.edit'))->assertOk();

    $this->travel(2)->minutes();

    $this->withHeaders($partial)->get(route('organization.edit'))->assertRedirectToRoute('login');

    $this->assertGuest();
});

it('does not count the broadcasting auth call as activity', function (): void {
    $this->freezeTime();

    $this->actingAs($this->owner)->get(route('organization.edit'))->assertOk();

    $this->travel(9)->minutes();

    $this->post('/broadcasting/auth', ['channel_name' => 'private-nothing', 'socket_id' => '1.1']);

    $this->travel(2)->minutes();

    $this->get(route('organization.edit'))->assertRedirectToRoute('login');
});

it('blocks the broadcasting auth call once the session has idled out', function (): void {
    $this->freezeTime();

    $this->actingAs($this->owner)->get(route('organization.edit'))->assertOk();

    $this->travel(11)->minutes();

    $this->post('/broadcasting/auth', ['channel_name' => 'private-nothing', 'socket_id' => '1.1'])->assertRedirectToRoute('login');
});

it('does nothing when the organization sets no timeout', function (): void {
    $this->organization->forceFill(['idle_timeout_minutes' => null])->save();

    $this->freezeTime();

    $this->actingAs($this->owner)->get(route('organization.edit'))->assertOk();

    $this->travel(600)->minutes();

    $this->get(route('organization.edit'))->assertOk();
});

it('never lets the timeout exceed the session lifetime', function (): void {
    config()->set('session.lifetime', 15);
    $this->organization->forceFill(['idle_timeout_minutes' => 600])->save();

    $this->freezeTime();

    $this->actingAs($this->owner)->get(route('organization.edit'))->assertOk();

    $this->travel(16)->minutes();

    $this->get(route('organization.edit'))->assertRedirectToRoute('login');
});

it('keeps a separate clock for each organization', function (): void {
    $this->freezeTime();

    $this->actingAs($this->owner)->get(route('organization.edit'))->assertOk();

    expect(session()->get('organization_last_activity.'.$this->organization->id))->toBeInt();
});

it('does not touch API tokens', function (): void {
    [, $bearer] = apiBearer($this->organization, user: $this->owner);

    $this->freezeTime();

    $this->withHeader('Authorization', $bearer)->getJson('/api/v1/users')->assertOk();

    $this->travel(600)->minutes();

    $this->withHeader('Authorization', $bearer)->getJson('/api/v1/users')->assertOk();
});

it('validates the timeout against the configured bounds', function (int $minutes): void {
    $this->actingAs($this->owner)
        ->patch(route('organization-security.update'), [
            'allowed_ip_ranges' => [],
            'idle_timeout_minutes' => $minutes,
        ])
        ->assertSessionHasErrors('idle_timeout_minutes');
})->with([4, 1441, 0]);

it('saves a timeout inside the bounds and clears it with null', function (): void {
    $this->actingAs($this->owner)
        ->patch(route('organization-security.update'), ['allowed_ip_ranges' => [], 'idle_timeout_minutes' => 45])
        ->assertSessionHasNoErrors();

    expect($this->organization->refresh()->idle_timeout_minutes)->toBe(45);

    $this->actingAs($this->owner)
        ->patch(route('organization-security.update'), ['allowed_ip_ranges' => [], 'idle_timeout_minutes' => null])
        ->assertSessionHasNoErrors();

    expect($this->organization->refresh()->idle_timeout_minutes)->toBeNull();
});
