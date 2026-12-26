<?php

declare(strict_types=1);

use App\Actions\CreateUser;
use App\Actions\DeleteUser;
use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

it('may delete a user', function (): void {
    $user = User::factory()->create();

    $action = resolve(DeleteUser::class);

    $action->handle($user);

    expect($user->exists)->toBeFalse();
});

it('refuses the last active platform admin', function (): void {
    $admin = User::factory()->superAdmin()->create();
    $disabled = User::factory()->superAdmin()->create(['is_active' => false]);

    expect(fn () => resolve(DeleteUser::class)->handle($admin))->toThrow(ValidationException::class)
        ->and($admin->fresh())->not->toBeNull()
        ->and($disabled->fresh())->not->toBeNull();
});

it('lets a platform admin go while another active one stays', function (): void {
    $admin = User::factory()->superAdmin()->create();
    User::factory()->superAdmin()->create();

    resolve(DeleteUser::class)->handle($admin);

    expect($admin->fresh())->toBeNull();
});

it('refuses the last active owner, also when the other owner is disabled', function (): void {
    $organization = Organization::factory()->create();
    $owner = User::factory()->forOrganization($organization)->create();
    $disabled = User::factory()->forOrganization($organization)->create();
    $disabled->forceFill(['is_active' => false])->save();

    expect(fn () => resolve(DeleteUser::class)->handle($owner))->toThrow(ValidationException::class)
        ->and($owner->fresh())->not->toBeNull();
});

it('lets an owner go while another active owner stays', function (): void {
    $organization = Organization::factory()->create();
    $owner = User::factory()->forOrganization($organization)->create();
    User::factory()->forOrganization($organization)->create();

    resolve(DeleteUser::class)->handle($owner);

    expect($owner->fresh())->toBeNull();
});

it('purges an account without asking either guard', function (): void {
    $organization = Organization::factory()->create();
    $owner = User::factory()->superAdmin()->forOrganization($organization)->create();

    resolve(DeleteUser::class)->purge($owner);

    expect($owner->fresh())->toBeNull();
});

it('lets a person who signed up go, alone in their personal organization', function (): void {
    $user = resolve(CreateUser::class)->handle(['name' => 'Sam Signup', 'email' => 'sam@example.com', 'email_verified_at' => now()], 'password');

    resolve(DeleteUser::class)->handle($user);

    expect($user->fresh())->toBeNull();
});

it('lets a member of an archived organization go', function (): void {
    $organization = Organization::factory()->create();
    $owner = User::factory()->forOrganization($organization)->create();
    User::factory()->forOrganization($organization)->create();
    User::query()->whereKeyNot($owner->id)->update(['is_active' => false]);
    $organization->delete();

    resolve(DeleteUser::class)->handle($owner);

    expect($owner->fresh())->toBeNull();
});

it('takes the open invitations of an organization the person is alone in', function (): void {
    $organization = Organization::factory()->create();
    $owner = User::factory()->forOrganization($organization)->create();
    OrganizationInvitation::factory()->create(['organization_id' => $organization->id, 'invited_by_user_id' => $owner->id]);
    $accepted = OrganizationInvitation::factory()->accepted()->create(['organization_id' => $organization->id, 'invited_by_user_id' => $owner->id]);

    resolve(DeleteUser::class)->handle($owner);

    expect(DB::table('organization_invitations')->where('organization_id', $organization->id)->pluck('id')->all())->toBe([$accepted->id]);
});
