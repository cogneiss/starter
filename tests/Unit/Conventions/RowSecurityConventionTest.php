<?php

declare(strict_types=1);

use App\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Every table with an organization_id column carries the organization_isolation
 * policy, read from the PostgreSQL catalog so a table added later is held to it.
 */
it('puts the organization_isolation policy on every table with an organization_id', function (): void {
    if (DB::getDriverName() !== 'pgsql') {
        $this->markTestSkipped('Row-level security is PostgreSQL only.');
    }

    $tables = collect(DB::select(
        "select c.table_name from information_schema.columns c
         join information_schema.tables t
           on t.table_schema = c.table_schema and t.table_name = c.table_name
         where c.table_schema = current_schema()
           and c.column_name = 'organization_id'
           and t.table_type = 'BASE TABLE'",
    ))->pluck('table_name');

    $policed = collect(DB::select(
        "select p.tablename, c.relrowsecurity
         from pg_policies p
         join pg_class c on c.relname = p.tablename
         join pg_namespace n on n.oid = c.relnamespace and n.nspname = p.schemaname
         where p.schemaname = current_schema() and p.policyname = 'organization_isolation'",
    ))->filter(fn (object $row): bool => (bool) $row->relrowsecurity)->pluck('tablename');

    // Read across organizations by design, so the policy would only break it.
    $excluded = ['organization_memberships'];

    expect($tables)->not->toBeEmpty()
        ->and($tables->diff($policed)->diff($excluded)->values()->all())->toBe([])
        ->and($policed->intersect($excluded)->values()->all())->toBe([]);
})->group('pgsql');

/**
 * A nullable organization_id means something per table, and the migration says
 * what: a platform row, a row raised outside any organization, or a mistake.
 * A new nullable column fails here until the migration's lists decide it.
 */
it('decides what a null organization_id means for every nullable table', function (): void {
    if (DB::getDriverName() !== 'pgsql') {
        $this->markTestSkipped('Row-level security is PostgreSQL only.');
    }

    $nullable = collect(DB::select(
        "select table_name from information_schema.columns
         where table_schema = current_schema() and column_name = 'organization_id' and is_nullable = 'YES'",
    ))->pluck('table_name')->sort()->values()->all();

    $platform = collect(DB::select(
        "select tablename from pg_policies where schemaname = current_schema() and policyname = 'platform_rows'",
    ))->pluck('tablename')->all();

    $strict = ['roles'];

    expect(array_values(array_diff($nullable, $strict)))->toEqualCanonicalizing($platform)
        ->and(array_diff($strict, $nullable))->toBe([]);
})->group('pgsql');

/**
 * A policed table whose model has no organization scope is read by something
 * other than the scope, so a query on it can disagree with the policy. Each
 * one is listed here with the reason, and a new one fails until it is.
 */
it('names every policed table whose model has no organization scope', function (): void {
    if (DB::getDriverName() !== 'pgsql') {
        $this->markTestSkipped('Row-level security is PostgreSQL only.');
    }

    $policed = collect(DB::select(
        "select tablename from pg_policies where schemaname = current_schema() and policyname = 'organization_isolation'",
    ))->pluck('tablename')->all();

    $unscoped = collect(glob(app_path('Models/*.php')))
        ->map(fn (string $file): string => 'App\\Models\\'.basename($file, '.php'))
        ->filter(fn (string $class): bool => is_subclass_of($class, Model::class))
        ->reject(fn (string $class): bool => in_array(BelongsToOrganization::class, class_uses_recursive($class), true))
        ->map(fn (string $class): string => new $class()->getTable())
        ->intersect($policed)
        ->sort()
        ->values()
        ->all();

    $listed = [
        'ai_memories' => 'per user, purged across organizations by DeleteUser',
        'announcements' => 'null organization means every organization',
        'audit_chains' => 'written by the audit hasher, null is the platform chain',
        'feature_overrides' => 'swept across organizations by ExpireFeatureOverridesCommand under bypass',
        'impersonation_logs' => 'platform trail, null organization allowed',
        'roles' => 'permission package model, team id is set by OrganizationContext',
    ];

    expect($unscoped)->toBe(array_keys($listed));
})->group('pgsql');
