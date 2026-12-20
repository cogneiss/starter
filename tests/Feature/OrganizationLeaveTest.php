<?php

declare(strict_types=1);

use App\Actions\LeaveOrganization;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\User;
use App\Support\Impersonation;
use App\Support\OrganizationContext;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;

it('lets a member leave and moves them to another organization', function (): void {
    $organization = Organization::factory()->create();
    $other = Organization::factory()->create();
    User::factory()->forOrganization($organization)->create();
    $member = User::factory()->forOrganization($other, 'Member')->create();
    OrganizationMembership::factory()->create(['organization_id' => $organization->id, 'user_id' => $member->id]);
    resolve(OrganizationContext::class)->runAs($organization, fn () => $member->assignRole('Member'));
    $member->forceFill(['current_organization_id' => $organization->id])->save();

    $this->actingAs($member)
        ->post(route('organization-leave.store'), ['password' => 'password'])
        ->assertRedirectToRoute('dashboard');

    expect($organization->memberships()->where('user_id', $member->id)->exists())->toBeFalse()
        ->and($member->fresh()?->current_organization_id)->toBe($other->id);
});

it('clears the current organization when nothing is left', function (): void {
    $organization = Organization::factory()->create();
    $owner = User::factory()->forOrganization($organization)->create();
    $member = User::factory()->forOrganization($organization, 'Member')->create();

    $this->actingAs($member)
        ->post(route('organization-leave.store'), ['password' => 'password'])
        ->assertRedirect();

    expect($member->fresh()?->current_organization_id)->toBeNull();
    expect($owner->fresh())->not->toBeNull();
});

it('refuses the last active owner', function (): void {
    $organization = Organization::factory()->create();
    $owner = User::factory()->forOrganization($organization)->create();

    $this->actingAs($owner)
        ->post(route('organization-leave.store'), ['password' => 'password'])
        ->assertSessionHasErrors('membership');

    expect($organization->memberships()->where('user_id', $owner->id)->exists())->toBeTrue();
});

it('refuses leaving a personal organization', function (): void {
    $organization = Organization::factory()->create(['personal' => true]);
    $owner = User::factory()->forOrganization($organization)->create();
    User::factory()->forOrganization($organization)->create();

    $this->actingAs($owner)
        ->post(route('organization-leave.store'), ['password' => 'password'])
        ->assertSessionHasErrors('membership');

    expect($organization->memberships()->where('user_id', $owner->id)->exists())->toBeTrue();
});

it('needs the right password', function (): void {
    $organization = Organization::factory()->create();
    User::factory()->forOrganization($organization)->create();
    $member = User::factory()->forOrganization($organization, 'Member')->create();

    $this->actingAs($member)
        ->post(route('organization-leave.store'), ['password' => 'wrong'])
        ->assertSessionHasErrors('password');

    expect($organization->memberships()->where('user_id', $member->id)->exists())->toBeTrue();
});

it('is forbidden while impersonating', function (): void {
    $organization = Organization::factory()->create();
    User::factory()->forOrganization($organization)->create();
    $member = User::factory()->forOrganization($organization, 'Member')->create();

    $this->actingAs($member)
        ->withSession([Impersonation::USER_KEY => $member->id])
        ->post(route('organization-leave.store'), ['password' => 'password'])
        ->assertForbidden();
});

/**
 * Known limit: one test process cannot stage two co-owners leaving at once, so
 * the lock is asserted from the queries: the organization row is read `for
 * update` inside a transaction before the owner count, and the membership is
 * deleted in that same transaction.
 */
it('locks the organization row before counting owners when an owner leaves', function (): void {
    $organization = Organization::factory()->create();
    $owner = User::factory()->forOrganization($organization)->create();
    User::factory()->forOrganization($organization)->create();
    $membership = $organization->memberships()->where('user_id', $owner->id)->sole();

    $outside = DB::transactionLevel();

    /** @var list<array{sql: string, level: int}> $queries */
    $queries = [];

    DB::listen(function (QueryExecuted $query) use (&$queries): void {
        $queries[] = ['sql' => mb_strtolower($query->sql), 'level' => DB::transactionLevel()];
    });

    resolve(LeaveOrganization::class)->handle($membership);

    $find = fn (callable $match): int|false => collect($queries)->search($match);

    $lock = $find(fn (array $q): bool => str_contains($q['sql'], 'from "organizations"') && str_contains($q['sql'], 'for update'));
    $count = $find(fn (array $q): bool => str_contains($q['sql'], 'count(*)') && str_contains($q['sql'], 'organization_memberships'));
    $delete = $find(fn (array $q): bool => str_starts_with($q['sql'], 'delete from "organization_memberships"'));

    expect($lock)->not->toBeFalse()
        ->and($count)->not->toBeFalse()
        ->and($delete)->not->toBeFalse()
        ->and($queries[$lock]['level'])->toBeGreaterThan($outside)
        ->and($lock)->toBeLessThan($count)
        ->and($queries[$delete]['level'])->toBe($queries[$lock]['level']);
})->group('pgvector');
