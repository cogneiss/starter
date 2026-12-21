<?php

declare(strict_types=1);

use App\Actions\RequestOrganizationAccess;
use App\Contracts\SeatGuard;
use App\Enums\AccessRequestStatus;
use App\Enums\DomainJoinMode;
use App\Models\Activity;
use App\Models\Organization;
use App\Models\OrganizationAccessRequest;
use App\Models\OrganizationDomain;
use App\Models\OrganizationMembership;
use App\Models\User;
use App\Notifications\OrganizationAccessRequestDecided;
use App\Notifications\OrganizationAccessRequested;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

function accessRequestActor(User $user): TestCase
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
        'join_mode' => DomainJoinMode::Request,
    ]);
    $this->person = User::factory()->create(['email' => 'ada@acme.com']);
});

function askToJoin(User $person, OrganizationDomain $domain)
{
    return accessRequestActor($person)->post(route('organization-join.store'), ['domain_id' => $domain->id]);
}

function pendingRequest(): OrganizationAccessRequest
{
    return OrganizationAccessRequest::withoutOrganizationScope()->sole();
}

it('creates one pending request and tells the approvers', function (): void {
    Notification::fake();

    askToJoin($this->person, $this->domain)->assertRedirect(route('organization-join.index'));
    askToJoin($this->person, $this->domain)->assertRedirect(route('organization-join.index'));

    $request = pendingRequest();

    expect($request->status)->toBe(AccessRequestStatus::Pending)
        ->and($request->user_id)->toBe($this->person->id)
        ->and($request->organization_domain_id)->toBe($this->domain->id)
        ->and(OrganizationMembership::query()->where('user_id', $this->person->id)->exists())->toBeFalse();

    Notification::assertSentTo($this->owner, OrganizationAccessRequested::class);
    Notification::assertCount(1);
});

it('writes an audit entry for the request', function (): void {
    askToJoin($this->person, $this->domain);

    expect(Activity::withoutOrganizationScope()->where('organization_id', $this->organization->id)->where('subject_type', (new OrganizationAccessRequest)->getMorphClass())->where('event', 'created')->exists())->toBeTrue();
});

it('shows the pending request on the join page so it can be withdrawn', function (): void {
    askToJoin($this->person, $this->domain);

    accessRequestActor($this->person)
        ->get(route('organization-join.index'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('organizations.0.joinMode', 'request')
            ->where('organizations.0.pendingRequestId', pendingRequest()->id));
});

it('lets an approver see and approve the request, joining through the seat guard', function (): void {
    askToJoin($this->person, $this->domain);
    $request = pendingRequest();

    accessRequestActor($this->owner)
        ->get(route('organization-access-request.index'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('organization-access-request/index')
            ->where('status', 'pending')
            ->where('requests.0.email', 'ada@acme.com'));

    Notification::fake();

    accessRequestActor($this->owner)
        ->patch(route('organization-access-request.update', $request), ['decision' => 'approve'])
        ->assertRedirect(route('organization-access-request.index'));

    $request->refresh();

    expect($request->status)->toBe(AccessRequestStatus::Approved)
        ->and($request->decided_by_id)->toBe($this->owner->id)
        ->and($request->decided_at)->not->toBeNull()
        ->and(OrganizationMembership::query()->where('organization_id', $this->organization->id)->where('user_id', $this->person->id)->exists())->toBeTrue();

    Notification::assertSentTo($this->person, OrganizationAccessRequestDecided::class);
    expect(Activity::withoutOrganizationScope()->where('event', 'joined_by_request')->exists())->toBeTrue();
});

it('rejects a request without joining anyone', function (): void {
    askToJoin($this->person, $this->domain);

    accessRequestActor($this->owner)
        ->patch(route('organization-access-request.update', pendingRequest()), ['decision' => 'reject']);

    expect(pendingRequest()->status)->toBe(AccessRequestStatus::Rejected)
        ->and(OrganizationMembership::query()->where('user_id', $this->person->id)->exists())->toBeFalse();
});

it('keeps a request pending when the seat limit refuses the approval', function (): void {
    askToJoin($this->person, $this->domain);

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

    accessRequestActor($this->owner)
        ->patch(route('organization-access-request.update', pendingRequest()), ['decision' => 'approve'])
        ->assertSessionHasErrors('seats');

    expect(pendingRequest()->status)->toBe(AccessRequestStatus::Pending);
});

it('cannot approve a withdrawn request', function (): void {
    askToJoin($this->person, $this->domain);
    $request = pendingRequest();

    accessRequestActor($this->person)
        ->delete(route('organization-join.destroy', $request->id))
        ->assertRedirect(route('organization-join.index'));

    expect($request->fresh()->status)->toBe(AccessRequestStatus::Withdrawn);

    accessRequestActor($this->owner)
        ->patch(route('organization-access-request.update', $request), ['decision' => 'approve'])
        ->assertSessionHasErrors('request');

    expect(OrganizationMembership::query()->where('user_id', $this->person->id)->exists())->toBeFalse();
});

it("cannot withdraw a decided request or someone else's request", function (): void {
    askToJoin($this->person, $this->domain);
    $request = pendingRequest();
    $stranger = User::factory()->create(['email' => 'eve@acme.com']);

    accessRequestActor($stranger)->delete(route('organization-join.destroy', $request->id))->assertNotFound();

    $request->forceFill(['status' => AccessRequestStatus::Rejected])->save();

    accessRequestActor($this->person)
        ->delete(route('organization-join.destroy', $request->id))
        ->assertSessionHasErrors('request');
});

it('lets the person ask again after a rejection', function (): void {
    askToJoin($this->person, $this->domain);
    accessRequestActor($this->owner)->patch(route('organization-access-request.update', pendingRequest()), ['decision' => 'reject']);

    askToJoin($this->person, $this->domain);

    expect(OrganizationAccessRequest::withoutOrganizationScope()->count())->toBe(2)
        ->and(OrganizationAccessRequest::withoutOrganizationScope()->where('status', AccessRequestStatus::Pending)->count())->toBe(1);
});

it('refuses self-approval', function (): void {
    $member = User::factory()->forOrganization($this->organization)->create(['email' => 'boss@acme.com']);
    OrganizationAccessRequest::factory()->create([
        'organization_id' => $this->organization->id,
        'user_id' => $member->id,
        'organization_domain_id' => $this->domain->id,
    ]);

    accessRequestActor($member)
        ->patch(route('organization-access-request.update', pendingRequest()), ['decision' => 'approve'])
        ->assertSessionHasErrors('request');

    expect(pendingRequest()->status)->toBe(AccessRequestStatus::Pending);
});

it('refuses approval once the domain no longer qualifies the person', function (): void {
    askToJoin($this->person, $this->domain);
    $this->domain->forceFill(['verified_at' => null])->save();

    accessRequestActor($this->owner)
        ->patch(route('organization-access-request.update', pendingRequest()), ['decision' => 'approve'])
        ->assertSessionHasErrors('request');

    expect(OrganizationMembership::query()->where('user_id', $this->person->id)->exists())->toBeFalse();
});

it('keeps decisions behind members.invite and the organization', function (): void {
    askToJoin($this->person, $this->domain);
    $request = pendingRequest();
    $member = User::factory()->forOrganization($this->organization, 'Member')->create();

    accessRequestActor($member)->get(route('organization-access-request.index'))->assertForbidden();
    accessRequestActor($member)->patch(route('organization-access-request.update', $request), ['decision' => 'approve'])->assertForbidden();

    $otherOrganization = Organization::factory()->create();
    $otherOwner = User::factory()->forOrganization($otherOrganization)->create();

    accessRequestActor($otherOwner)->patch(route('organization-access-request.update', $request), ['decision' => 'approve'])->assertNotFound();
    accessRequestActor($this->owner)->patch(route('organization-access-request.update', $request), ['decision' => 'maybe'])->assertSessionHasErrors('decision');
});

it('filters the approval screen by status and falls back to pending', function (): void {
    OrganizationAccessRequest::factory()->status(AccessRequestStatus::Rejected)->create(['organization_id' => $this->organization->id]);

    accessRequestActor($this->owner)
        ->get(route('organization-access-request.index', ['status' => 'rejected']))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('status', 'rejected')->has('requests', 1));

    accessRequestActor($this->owner)
        ->get(route('organization-access-request.index', ['status' => 'bogus']))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('status', 'pending')->has('requests', 0));
});

it('refuses a request on a domain set to auto and a request-mode join on a non-matching person', function (): void {
    $stranger = User::factory()->create(['email' => 'eve@other.com']);

    askToJoin($stranger, $this->domain)->assertNotFound();

    expect(OrganizationAccessRequest::withoutOrganizationScope()->exists())->toBeFalse();

    $this->domain->forceFill(['join_mode' => DomainJoinMode::Auto])->save();

    $action = resolve(RequestOrganizationAccess::class);

    expect(fn () => $action->handle($this->person, $this->domain))->toThrow(ValidationException::class);
});
