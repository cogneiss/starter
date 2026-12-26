<?php

declare(strict_types=1);

use App\Actions\AssertNotLastActiveOwner;
use App\Actions\DeleteAccount;
use App\Actions\DisableUser;
use App\Actions\EnableUser;
use App\Models\Activity;
use App\Models\ImpersonationLog;
use App\Models\Organization;
use App\Models\User;
use App\Support\Impersonation;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Factory;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;

function statusEntries(): int
{
    return Activity::withoutOrganizationScope()->where('log_name', 'admin')->where('event', 'updated')->count();
}

function openImpersonation(User $admin, User $target): array
{
    $log = ImpersonationLog::factory()->create([
        'impersonator_user_id' => $admin->id,
        'impersonated_user_id' => $target->id,
        'ended_at' => null,
    ]);

    return [$log, [Impersonation::USER_KEY => $admin->id, Impersonation::LOG_KEY => $log->id]];
}

beforeEach(function (): void {
    $this->admin = User::factory()->superAdmin()->create();
    $this->organization = Organization::factory()->create();
    $this->target = User::factory()->forOrganization($this->organization, 'Member')->withoutTwoFactor()->create();
});

it('disables a user: the next web request goes to login, sessions are gone and the remember token changes', function (): void {
    $before = $this->target->remember_token;
    DB::table('sessions')->insert(['id' => 'gone', 'user_id' => $this->target->id, 'ip_address' => null, 'user_agent' => null, 'payload' => '', 'last_activity' => now()->timestamp]);

    $this->actingAs($this->admin)
        ->patch(route('admin.users.update', $this->target), ['is_active' => false])
        ->assertRedirect();

    expect($this->target->fresh()?->is_active)->toBeFalse()
        ->and($this->target->fresh()?->remember_token)->not->toBe($before)
        ->and(DB::table('sessions')->where('user_id', $this->target->id)->count())->toBe(0);

    $this->actingAs($this->target)
        ->get(route('dashboard'))
        ->assertRedirectToRoute('login');
});

it('blocks a bearer token while disabled and restores it on enable, without revoking it', function (): void {
    [$token, $bearer] = apiBearer($this->organization, user: $this->target);

    $this->withHeader('Authorization', $bearer)->getJson('/api/v1/users')->assertOk();

    resolve(DisableUser::class)->handle($this->admin, $this->target);
    resolve(Factory::class)->forgetGuards();

    $this->withHeader('Authorization', $bearer)->getJson('/api/v1/users')->assertUnauthorized();
    expect($token->fresh()?->revoked_at)->toBeNull();

    resolve(EnableUser::class)->handle($this->admin, $this->target);
    resolve(Factory::class)->forgetGuards();

    $this->withHeader('Authorization', $bearer)->getJson('/api/v1/users')->assertOk();
});

it('enables a disabled user through the route', function (): void {
    $this->target->forceFill(['is_active' => false])->save();

    $this->actingAs($this->admin)
        ->patch(route('admin.users.update', $this->target), ['is_active' => true])
        ->assertRedirect();

    expect($this->target->fresh()?->is_active)->toBeTrue();
});

it('refuses to disable yourself', function (): void {
    $this->actingAs($this->admin)
        ->patch(route('admin.users.update', $this->admin), ['is_active' => false])
        ->assertSessionHasErrors('is_active');

    expect($this->admin->fresh()?->is_active)->toBeTrue()
        ->and(statusEntries())->toBe(0);
});

it('answers 404 for an organization owner', function (): void {
    $owner = User::factory()->forOrganization($this->organization)->withoutTwoFactor()->create();

    $this->actingAs($owner)
        ->patch(route('admin.users.update', $this->target), ['is_active' => false])
        ->assertNotFound();

    expect($this->target->fresh()?->is_active)->toBeTrue();
});

it('refuses a value that is not a boolean', function (): void {
    $this->actingAs($this->admin)
        ->patch(route('admin.users.update', $this->target), ['is_active' => 'maybe'])
        ->assertSessionHasErrors('is_active');
});

it('refuses the route with a 403 while impersonating', function (): void {
    [, $session] = openImpersonation($this->admin, $this->target);

    $this->actingAs($this->target)
        ->withSession($session)
        ->patch(route('admin.users.update', $this->admin), ['is_active' => false])
        ->assertForbidden();

    expect($this->admin->fresh()?->is_active)->toBeTrue();
});

it('registers the not-impersonating middleware on the route', function (): void {
    $route = Route::getRoutes()->getByName('admin.users.update');

    expect($route?->gatherMiddleware())->toContain('not-impersonating');
});

it('closes the log of an admin who was impersonating the disabled user', function (): void {
    $second = User::factory()->superAdmin()->create();
    [$log] = openImpersonation($this->admin, $this->target);

    resolve(DisableUser::class)->handle($second, $this->target);

    expect($log->fresh()?->ended_at)->not->toBeNull();
});

it('lets two admins disable each other only once', function (): void {
    $other = User::factory()->superAdmin()->create();

    resolve(DisableUser::class)->handle($this->admin, $other);

    expect(fn () => resolve(DisableUser::class)->handle($other, $this->admin))->toThrow(AuthorizationException::class)
        ->and($this->admin->fresh()?->is_active)->toBeTrue()
        ->and($other->fresh()?->is_active)->toBeFalse();
});

it('can disable another platform admin while one stays active', function (): void {
    $other = User::factory()->superAdmin()->create();

    resolve(DisableUser::class)->handle($this->admin, $other);

    expect($other->fresh()?->is_active)->toBeFalse();
});

it('refuses an actor who is not an active platform admin', function (): void {
    $member = User::factory()->forOrganization($this->organization)->create();

    expect(fn () => resolve(DisableUser::class)->handle($member, $this->target))->toThrow(AuthorizationException::class)
        ->and(fn () => resolve(EnableUser::class)->handle($member, $this->target))->toThrow(AuthorizationException::class)
        ->and(fn () => resolve(DisableUser::class)->handle($this->admin, $this->admin))->toThrow(ValidationException::class);
});

it('never revives an anonymised account', function (): void {
    resolve(DeleteAccount::class)->handle($this->target);

    $this->actingAs($this->admin)
        ->patch(route('admin.users.update', $this->target->id), ['is_active' => true])
        ->assertNotFound();

    expect(fn () => resolve(EnableUser::class)->handle($this->admin, $this->target))->toThrow(ModelNotFoundException::class)
        ->and(fn () => resolve(DisableUser::class)->handle($this->admin, $this->target))->toThrow(ModelNotFoundException::class)
        ->and(User::withTrashed()->find($this->target->id)?->is_active)->toBeFalse();
});

it('ends the session of an impersonating admin who was disabled, and closes the log', function (): void {
    [$log, $session] = openImpersonation($this->admin, $this->target);
    $second = User::factory()->superAdmin()->create();

    resolve(DisableUser::class)->handle($second, $this->admin);

    expect($log->fresh()?->ended_at)->not->toBeNull();

    [$open, $session] = openImpersonation($this->admin, $this->target);

    $this->actingAs($this->target)
        ->withSession($session)
        ->get(route('dashboard'))
        ->assertRedirectToRoute('login');

    expect($open->fresh()?->ended_at)->not->toBeNull();
});

it('ends an impersonation whose admin is gone', function (): void {
    [$log, $session] = openImpersonation($this->admin, $this->target);
    $this->admin->delete();

    $this->actingAs($this->target)
        ->withSession($session)
        ->get(route('dashboard'))
        ->assertRedirectToRoute('login');

    expect($log->fresh()?->ended_at)->not->toBeNull();
});

it('keeps an impersonation whose admin is active', function (): void {
    [, $session] = openImpersonation($this->admin, $this->target);

    $this->actingAs($this->target)
        ->withSession($session)
        ->get(route('dashboard'))
        ->assertOk();
});

it('writes one audit entry per change, holds no personal data, and the chain verifies', function (): void {
    resolve(DisableUser::class)->handle($this->admin, $this->target);
    resolve(DisableUser::class)->handle($this->admin, $this->target);

    $entry = Activity::withoutOrganizationScope()->where('log_name', 'admin')->where('event', 'updated')->sole();

    expect(statusEntries())->toBe(1)
        ->and($entry->organization_id)->toBeNull()
        ->and($entry->causer_id)->toBe($this->admin->id)
        ->and($entry->properties->all())->toBe(['user_id' => $this->target->id, 'is_active' => false])
        ->and($entry->description.json_encode($entry->properties))->not->toContain($this->target->email)->not->toContain($this->target->name);

    resolve(EnableUser::class)->handle($this->admin, $this->target);
    resolve(EnableUser::class)->handle($this->admin, $this->target);

    expect(statusEntries())->toBe(2)
        ->and(Artisan::call('audit:verify'))->toBe(0);
});

it('closes an open impersonation log of the disabled user', function (): void {
    $admin = User::factory()->superAdmin()->create();
    [$log] = openImpersonation($admin, $this->target);

    resolve(DisableUser::class)->handle($this->admin, $admin);

    expect($log->fresh()?->ended_at)->not->toBeNull();
});

it('does not count a disabled owner as an active owner', function (): void {
    $organization = Organization::factory()->create();
    $disabled = User::factory()->forOrganization($organization)->withoutTwoFactor()->create();
    $active = User::factory()->forOrganization($organization)->withoutTwoFactor()->create();
    $disabled->forceFill(['is_active' => false])->save();

    $own = $organization->memberships()->where('user_id', $active->id)->sole();
    $other = $organization->memberships()->where('user_id', $disabled->id)->sole();

    expect(fn () => resolve(AssertNotLastActiveOwner::class)->handle($own))->toThrow(ValidationException::class);
    resolve(AssertNotLastActiveOwner::class)->handle($other);

    $this->actingAs($active)
        ->post(route('organization-leave.store'), ['password' => 'password'])
        ->assertSessionHasErrors('membership');
});
