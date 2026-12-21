<?php

declare(strict_types=1);

use App\Models\Activity;
use App\Models\AuditChain;
use App\Models\Organization;
use App\Support\AuditChain\Hasher;
use Illuminate\Support\Facades\DB;

it('writes the anchor for the last deleted row and verify still passes', function (): void {
    $organization = Organization::factory()->create();
    $expired = now()->subDays(config()->integer('audit.retention') + 1);

    $old = Activity::factory()->count(2)->create(['organization_id' => $organization->id, 'created_at' => $expired]);
    $young = Activity::factory()->count(2)->create(['organization_id' => $organization->id]);

    $this->artisan('audit:prune')->expectsOutputToContain('Pruned 2 audit log row(s).')->assertSuccessful();

    $chain = AuditChain::query()->where('chain_key', 'organization:'.$organization->id)->sole();

    expect($chain->anchor_hash)->toBe($old[1]->hash)
        ->and($chain->anchor_activity_id)->toBe($old[1]->id)
        ->and($chain->anchored_at)->not->toBeNull()
        ->and(DB::table('activity_log')->orderBy('id')->pluck('id')->all())->toBe([$young[0]->id, $young[1]->id]);

    $this->artisan('audit:verify')->assertSuccessful();
});

it('leaves the anchor alone when nothing expired', function (): void {
    $organization = Organization::factory()->create();
    Activity::factory()->create(['organization_id' => $organization->id]);

    $this->artisan('audit:prune')->expectsOutputToContain('Pruned 0 audit log row(s).')->assertSuccessful();

    expect(AuditChain::query()->sole()->anchor_hash)->toBe(Hasher::GENESIS);
});

it('keeps verify passing when every row was pruned, and across a second prune', function (): void {
    $organization = Organization::factory()->create();
    $expired = now()->subDays(config()->integer('audit.retention') + 1);

    $first = Activity::factory()->create(['organization_id' => $organization->id, 'created_at' => $expired]);
    $this->artisan('audit:prune')->assertSuccessful();
    $this->artisan('audit:verify')->assertSuccessful();

    $second = Activity::factory()->create(['organization_id' => $organization->id, 'created_at' => $expired]);
    expect($second->previous_hash)->toBe($first->hash);

    $this->artisan('audit:prune')->assertSuccessful();

    expect(AuditChain::query()->sole()->anchor_hash)->toBe($second->hash);
    $this->artisan('audit:verify')->assertSuccessful();
});

it('prunes each organization and the platform chain on its own anchor', function (): void {
    [$one, $two] = Organization::factory()->count(2)->create();
    $expired = now()->subDays(config()->integer('audit.retention') + 1);

    Activity::factory()->create(['organization_id' => $one->id, 'created_at' => $expired]);
    Activity::factory()->create(['organization_id' => $one->id]);
    Activity::factory()->create(['organization_id' => $two->id]);
    $platformOld = Activity::factory()->create(['organization_id' => null, 'created_at' => $expired]);

    $this->artisan('audit:prune')->expectsOutputToContain('Pruned 2 audit log row(s).')->assertSuccessful();

    expect(AuditChain::query()->where('chain_key', 'platform')->sole()->anchor_hash)->toBe($platformOld->hash)
        ->and(AuditChain::query()->where('chain_key', 'organization:'.$two->id)->sole()->anchor_hash)->toBe(Hasher::GENESIS);

    $this->artisan('audit:verify')->assertSuccessful();
});

it('prunes expired rows that never had a chain', function (): void {
    $organization = Organization::factory()->create();
    $id = DB::table('activity_log')->insertGetId([
        'organization_id' => $organization->id,
        'description' => 'legacy',
        'created_at' => now()->subDays(config()->integer('audit.retention') + 1),
        'updated_at' => now(),
    ]);

    $this->artisan('audit:prune')->expectsOutputToContain('Pruned 1 audit log row(s).')->assertSuccessful();

    expect(DB::table('activity_log')->where('id', $id)->exists())->toBeFalse();
});

it('keeps an expired row stuck behind a newer one until the newer one expires', function (): void {
    $organization = Organization::factory()->create();

    Activity::factory()->create(['organization_id' => $organization->id]);
    $backdated = Activity::factory()->create([
        'organization_id' => $organization->id,
        'created_at' => now()->subDays(config()->integer('audit.retention') + 1),
    ]);

    $this->artisan('audit:prune')->expectsOutputToContain('Pruned 0 audit log row(s).')->assertSuccessful();

    expect(DB::table('activity_log')->where('id', $backdated->id)->exists())->toBeTrue();
    $this->artisan('audit:verify')->assertSuccessful();
});

it('prunes legacy null-hash rows before the chain began without moving the anchor', function (): void {
    $organization = Organization::factory()->create();
    $expired = now()->subDays(config()->integer('audit.retention') + 1);

    DB::table('activity_log')->insert([
        'organization_id' => $organization->id,
        'description' => 'legacy',
        'created_at' => $expired,
        'updated_at' => $expired,
    ]);
    Activity::factory()->create(['organization_id' => $organization->id, 'created_at' => $expired]);

    $this->artisan('audit:prune')->assertSuccessful();
    $this->artisan('audit:verify')->assertSuccessful();

    expect(DB::table('activity_log')->count())->toBe(0);
});

it('refuses to prune and deletes nothing when a backdated row no longer fits the chain', function (): void {
    $organization = Organization::factory()->create();
    $expired = now()->subDays(config()->integer('audit.retention') + 1);

    Activity::factory()->create(['organization_id' => $organization->id, 'created_at' => $expired]);
    $victim = Activity::factory()->create(['organization_id' => $organization->id]);
    Activity::factory()->create(['organization_id' => $organization->id]);

    DB::table('activity_log')->where('id', $victim->id)->update(['created_at' => $expired]);

    $this->artisan('audit:prune')
        ->expectsOutputToContain(sprintf('failed at row %d.', $victim->id))
        ->assertFailed();

    expect(DB::table('activity_log')->count())->toBe(3)
        ->and(AuditChain::query()->sole()->anchor_hash)->toBe(Hasher::GENESIS);
});
