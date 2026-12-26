<?php

declare(strict_types=1);

use App\Actions\DisableUser;
use App\Actions\EnableUser;
use App\Billing\PlanSeatGuard;
use App\Contracts\SeatGuard;
use App\Data\SeatUsageData;
use App\Jobs\RecountOrganizationSeats;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;

beforeEach(function (): void {
    $this->admin = User::factory()->superAdmin()->create();
    $this->organization = Organization::factory()->create();
    $this->target = User::factory()->forOrganization($this->organization, 'Member')->withoutTwoFactor()->create();
});

it('recounts seats for every active membership on both actions', function (): void {
    Queue::fake();
    $second = Organization::factory()->create();
    User::factory()->forOrganization($second)->create();
    OrganizationMembership::factory()->create(['organization_id' => $second->id, 'user_id' => $this->target->id]);
    $guard = resolve(PlanSeatGuard::class);
    $before = $guard->activeMembers($this->organization);

    resolve(DisableUser::class)->handle($this->admin, $this->target);

    Queue::assertPushed(RecountOrganizationSeats::class, 2);
    expect($guard->activeMembers($this->organization))->toBe($before - 1);

    Cache::flush();
    Queue::fake();

    resolve(EnableUser::class)->handle($this->admin, $this->target);

    Queue::assertPushed(RecountOrganizationSeats::class, 2);
    expect($guard->activeMembers($this->organization))->toBe($before);
});

it('enables a user even when the organization is at its seat limit', function (): void {
    resolve(DisableUser::class)->handle($this->admin, $this->target);

    app()->instance(SeatGuard::class, new class implements SeatGuard
    {
        public function assertCanAdd(Organization $organization, int $adding = 1): void
        {
            throw ValidationException::withMessages(['seats' => 'full']);
        }

        public function usage(Organization $organization): ?SeatUsageData
        {
            return null;
        }
    });

    resolve(EnableUser::class)->handle($this->admin, $this->target);

    expect($this->target->fresh()?->is_active)->toBeTrue();
});
