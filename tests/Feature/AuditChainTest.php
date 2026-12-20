<?php

declare(strict_types=1);

use App\Models\Activity;
use App\Models\AuditChain;
use App\Models\Organization;
use App\Support\AuditChain\Hasher;
use Illuminate\Support\Facades\DB;

it('links each row to the one before it and moves the head', function (): void {
    $organization = Organization::factory()->create();

    $first = Activity::factory()->create(['organization_id' => $organization->id]);
    $second = Activity::factory()->create(['organization_id' => $organization->id]);

    $chain = AuditChain::query()->where('chain_key', 'organization:'.$organization->id)->sole();

    expect($first->previous_hash)->toBe(Hasher::GENESIS)
        ->and($second->previous_hash)->toBe($first->hash)
        ->and($chain->head_hash)->toBe($second->hash)
        ->and($chain->head_activity_id)->toBe($second->id)
        ->and($chain->organization_id)->toBe($organization->id);
});

it('keeps two organizations on independent chains', function (): void {
    [$one, $two] = Organization::factory()->count(2)->create();

    Activity::factory()->create(['organization_id' => $one->id]);
    $other = Activity::factory()->create(['organization_id' => $two->id]);

    expect($other->previous_hash)->toBe(Hasher::GENESIS)
        ->and(AuditChain::query()->count())->toBe(2);
});

it('chains platform rows with no organization on the platform chain', function (): void {
    $row = Activity::factory()->create(['organization_id' => null]);

    $chain = AuditChain::query()->where('chain_key', 'platform')->sole();

    expect($chain->organization_id)->toBeNull()
        ->and($chain->head_hash)->toBe($row->hash);
});

it('refuses to edit or delete a row through the model', function (): void {
    $row = Activity::factory()->create();

    expect(fn () => $row->update(['description' => 'changed']))->toThrow(LogicException::class)
        ->and(fn () => $row->delete())->toThrow(LogicException::class)
        ->and(DB::table('activity_log')->where('id', $row->id)->value('description'))->toBe('created ApiToken');
});

it('builds a factory chain row for an organization and for the platform', function (): void {
    expect(AuditChain::factory()->create()->chain_key)->toStartWith('organization:')
        ->and(AuditChain::factory()->platform()->create()->chain_key)->toBe('platform')
        ->and(AuditChain::factory()->create()->organization)->toBeInstanceOf(Organization::class);
});
