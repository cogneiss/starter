<?php

declare(strict_types=1);

use App\Actions\DisableUser;
use App\Actions\EnableUser;
use App\Billing\PlanSeatGuard;
use App\Jobs\RecountOrganizationSeats;
use App\Models\Organization;
use App\Models\OrganizationMembership;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;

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
