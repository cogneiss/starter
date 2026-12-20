<?php

declare(strict_types=1);

use App\Models\Activity;
use App\Models\AuditChain;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->organization = Organization::factory()->create();
    $this->rows = Activity::factory()->count(4)->create(['organization_id' => $this->organization->id]);
    $this->chainKey = 'organization:'.$this->organization->id;
});

it('passes on an untouched chain', function (): void {
    $this->artisan('audit:verify')->expectsOutputToContain('Verified 1 audit chain(s).')->assertSuccessful();
});

it('fails and names the row when a row is edited through the query builder', function (): void {
    $edited = $this->rows[1];
    DB::table('activity_log')->where('id', $edited->id)->update(['description' => 'tampered']);

    $this->artisan('audit:verify')
        ->expectsOutputToContain(sprintf('Audit chain %s failed at row %d.', $this->chainKey, $edited->id))
        ->doesntExpectOutputToContain('tampered')
        ->assertFailed();
});

it('fails at the row after a row deleted mid-chain', function (): void {
    DB::table('activity_log')->where('id', $this->rows[1]->id)->delete();

    $this->artisan('audit:verify')
        ->expectsOutputToContain(sprintf('failed at row %d.', $this->rows[2]->id))
        ->assertFailed();
});

it('fails when the tail is deleted', function (): void {
    DB::table('activity_log')->where('id', $this->rows[3]->id)->delete();

    $this->artisan('audit:verify')
        ->expectsOutputToContain(sprintf('failed at row %d.', $this->rows[3]->id))
        ->assertFailed();
});

it('fails when every row is deleted but the chain remembers a head', function (): void {
    DB::table('activity_log')->where('organization_id', $this->organization->id)->delete();
    AuditChain::query()->where('chain_key', $this->chainKey)->update(['head_activity_id' => null]);

    $this->artisan('audit:verify')->expectsOutputToContain('the tail is missing')->assertFailed();
});

it('fails when two rows swap places', function (): void {
    [$a, $b] = [$this->rows[1], $this->rows[2]];

    DB::table('activity_log')->where('id', $a->id)->update(['previous_hash' => $b->previous_hash, 'hash' => $b->hash]);
    DB::table('activity_log')->where('id', $b->id)->update(['previous_hash' => $a->previous_hash, 'hash' => $a->hash]);

    $this->artisan('audit:verify')->expectsOutputToContain(sprintf('failed at row %d.', $a->id))->assertFailed();
});

it('accepts null hashes only before the first hashed row', function (): void {
    $organization = Organization::factory()->create();
    DB::table('activity_log')->insert(['organization_id' => $organization->id, 'description' => 'legacy', 'created_at' => now(), 'updated_at' => now()]);
    $rows = Activity::factory()->count(2)->create(['organization_id' => $organization->id]);

    $this->artisan('audit:verify', ['--organization' => $organization->id])->assertSuccessful();

    DB::table('activity_log')->where('id', $rows[1]->id)->update(['hash' => null]);

    $this->artisan('audit:verify', ['--organization' => $organization->id])
        ->expectsOutputToContain(sprintf('failed at row %d.', $rows[1]->id))
        ->assertFailed();
});

it('verifies the platform chain and keeps organizations independent', function (): void {
    $other = Organization::factory()->create();
    Activity::factory()->create(['organization_id' => $other->id]);
    $platform = Activity::factory()->create(['organization_id' => null]);

    $this->artisan('audit:verify')->expectsOutputToContain('Verified 3 audit chain(s).')->assertSuccessful();

    DB::table('activity_log')->where('id', $platform->id)->update(['event' => 'tampered']);

    $this->artisan('audit:verify --organization=platform')->expectsOutputToContain('Audit chain platform failed')->assertFailed();
    $this->artisan('audit:verify', ['--organization' => $other->id])->assertSuccessful();
    $this->artisan('audit:verify', ['--organization' => $this->organization->id])->assertSuccessful();
});

it('fails when an organization chain record was deleted', function (): void {
    AuditChain::query()->where('chain_key', $this->chainKey)->delete();

    $this->artisan('audit:verify')->expectsOutputToContain($this->chainKey.' has hashed rows but no chain record')->assertFailed();
});
