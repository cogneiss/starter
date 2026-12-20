<?php

declare(strict_types=1);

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

    expect($tables)->not->toBeEmpty()
        ->and($tables->diff($policed)->values()->all())->toBe([]);
})->group('pgsql');
