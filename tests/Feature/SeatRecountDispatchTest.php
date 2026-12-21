<?php

declare(strict_types=1);

use App\Actions\ArchiveOrganization;
use App\Actions\DeleteAccount;
use App\Actions\DeleteUser;
use App\Actions\LeaveOrganization;
use App\Actions\ReactivateOrganizationMembership;
use App\Actions\RemoveOrganizationMembership;
use App\Actions\SuspendOrganizationMembership;
use App\Contracts\SeatSync;
use App\Enums\MembershipStatus;
use App\Jobs\RecountOrganizationSeats;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

function seatedMember(Organization $organization): OrganizationMembership
{
    $user = User::factory()->forOrganization($organization, 'Member')->create();

    return $organization->memberships()->where('user_id', $user->id)->sole();
}

function assertRecountFor(Organization $organization, int $times = 1): void
{
    Queue::assertPushed(RecountOrganizationSeats::class, $times);
    Queue::assertPushed(RecountOrganizationSeats::class, fn (RecountOrganizationSeats $job): bool => $job->organizationId === $organization->id);
}

beforeEach(function (): void {
    $this->organization = Organization::factory()->create();
    $this->owner = User::factory()->forOrganization($this->organization)->create();
    $this->member = seatedMember($this->organization);
    Queue::fake();
});

it('recounts when a member is removed', function (): void {
    resolve(RemoveOrganizationMembership::class)->handle($this->member);

    assertRecountFor($this->organization);
});

it('recounts when a member leaves', function (): void {
    resolve(LeaveOrganization::class)->handle($this->member);

    assertRecountFor($this->organization);
});

it('recounts when a member is suspended', function (): void {
    resolve(SuspendOrganizationMembership::class)->handle($this->member);

    assertRecountFor($this->organization);
});

it('recounts when a suspended member is reactivated', function (): void {
    $this->member->forceFill(['status' => MembershipStatus::Suspended])->save();

    resolve(ReactivateOrganizationMembership::class)->handle($this->member);

    assertRecountFor($this->organization);
});

it('does not recount when reactivating a member who is already active', function (): void {
    resolve(ReactivateOrganizationMembership::class)->handle($this->member);

    Queue::assertNothingPushed();
});

it('recounts every organization a deleted account belonged to', function (): void {
    $other = Organization::factory()->create();
    $user = User::factory()->forOrganization($other, 'Member')->create();
    OrganizationMembership::factory()->create(['organization_id' => $this->organization->id, 'user_id' => $user->id]);

    resolve(DeleteUser::class)->handle($user);

    assertRecountFor($other, 2);
    assertRecountFor($this->organization, 2);
});

it('recounts every organization an anonymised account belonged to', function (): void {
    $other = Organization::factory()->create();
    $user = User::factory()->forOrganization($other, 'Member')->create();
    OrganizationMembership::factory()->create(['organization_id' => $this->organization->id, 'user_id' => $user->id]);

    resolve(DeleteAccount::class)->handle($user);

    assertRecountFor($other, 2);
    assertRecountFor($this->organization, 2);
});

it('recounts an archived organization', function (): void {
    resolve(ArchiveOrganization::class)->handle($this->organization);

    assertRecountFor($this->organization);
});

it('collapses a bulk remove into one recount per organization, through the per-member actions', function (): void {
    $second = seatedMember($this->organization);

    $this->actingAs($this->owner)
        ->fromRoute('organization-member.edit')
        ->post(route('organization-member.bulk'), [
            'action' => 'remove',
            'ids' => [$this->member->id, $second->id],
        ])
        ->assertRedirectToRoute('organization-member.edit');

    expect(OrganizationMembership::query()->whereKey([$this->member->id, $second->id])->count())->toBe(0);

    assertRecountFor($this->organization);
});

it('asks the seat sync to settle the organization, including an archived one', function (): void {
    $this->organization->delete();

    $sync = Mockery::mock(SeatSync::class);
    $sync->shouldReceive('sync')->once()->withArgs(fn (Organization $organization): bool => $organization->id === $this->organization->id);

    new RecountOrganizationSeats($this->organization->id)->handle($sync);
});

it('does nothing for an organization that no longer exists', function (): void {
    $sync = Mockery::mock(SeatSync::class);
    $sync->shouldNotReceive('sync');

    new RecountOrganizationSeats((string) Str::uuid())->handle($sync);
});
