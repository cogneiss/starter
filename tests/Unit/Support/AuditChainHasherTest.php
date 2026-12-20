<?php

declare(strict_types=1);

use App\Support\AuditChain\Hasher;

function auditRow(array $overrides = []): array
{
    return array_merge([
        'organization_id' => 'org-1',
        'log_name' => 'audit',
        'description' => 'created ApiToken',
        'subject_type' => 'api_token',
        'subject_id' => 'subject-1',
        'event' => 'created',
        'attribute_changes' => '{"b":1,"a":{"y":2,"x":1}}',
        'properties' => '[]',
        'created_at' => '2026-12-21 10:00:00',
    ], $overrides);
}

it('hashes the same row to the same value and the hash depends on the previous hash', function (): void {
    $hasher = new Hasher;

    expect($hasher->hash(Hasher::GENESIS, auditRow()))->toBe($hasher->hash(Hasher::GENESIS, auditRow()))
        ->and($hasher->hash(Hasher::GENESIS, auditRow()))->toHaveLength(64)
        ->and($hasher->hash(str_repeat('1', 64), auditRow()))->not->toBe($hasher->hash(Hasher::GENESIS, auditRow()));
});

it('ignores key order inside the json columns and the form of the timestamp', function (): void {
    $hasher = new Hasher;

    $reordered = auditRow([
        'attribute_changes' => '{"a":{"x":1,"y":2},"b":1}',
        'created_at' => new DateTimeImmutable('2026-12-21T12:00:00+02:00'),
    ]);

    expect($hasher->hash(Hasher::GENESIS, $reordered))->toBe($hasher->hash(Hasher::GENESIS, auditRow()));
});

it('changes the hash when any hashed field changes', function (string $field, mixed $value): void {
    $hasher = new Hasher;

    expect($hasher->hash(Hasher::GENESIS, auditRow([$field => $value])))->not->toBe($hasher->hash(Hasher::GENESIS, auditRow()));
})->with([
    ['organization_id', 'org-2'],
    ['log_name', 'other'],
    ['description', 'deleted ApiToken'],
    ['subject_type', 'webhook'],
    ['subject_id', 'subject-2'],
    ['event', 'deleted'],
    ['attribute_changes', '{"b":2}'],
    ['properties', '{"k":"v"}'],
    ['created_at', '2026-12-21 10:00:01'],
    ['organization_id', null],
]);

it('does not hash the causer', function (): void {
    $hasher = new Hasher;

    expect($hasher->hash(Hasher::GENESIS, auditRow(['causer_type' => 'user', 'causer_id' => 'u-1'])))
        ->toBe($hasher->hash(Hasher::GENESIS, auditRow()));
});

it('keeps null columns null', function (): void {
    expect((new Hasher)->fields(auditRow(['attribute_changes' => null, 'created_at' => null])))
        ->toMatchArray(['attribute_changes' => null, 'created_at' => null]);
});
