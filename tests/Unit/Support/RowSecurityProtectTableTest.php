<?php

declare(strict_types=1);

use App\Support\RowSecurity;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * @return array{policies: list<string>, enabled: bool}
 */
function rlsState(string $table): array
{
    $policies = collect(DB::select(
        'select policyname from pg_policies where schemaname = current_schema() and tablename = ?',
        [$table],
    ))->pluck('policyname')->all();

    $enabled = (bool) DB::selectOne(
        'select c.relrowsecurity from pg_class c join pg_namespace n on n.oid = c.relnamespace
         where n.nspname = current_schema() and c.relname = ?',
        [$table],
    )->relrowsecurity;

    return ['policies' => $policies, 'enabled' => $enabled];
}

function createLaterTable(): void
{
    Schema::create('rls_later_things', function ($table): void {
        $table->id();
        $table->foreignUuid('organization_id')->nullable();
    });
}

it('puts the organization_isolation policy on a table created later and takes it off again', function (): void {
    createLaterTable();

    expect(rlsState('rls_later_things'))->toBe(['policies' => [], 'enabled' => false]);

    RowSecurity::protectTable('rls_later_things');

    expect(rlsState('rls_later_things'))->toBe(['policies' => ['organization_isolation'], 'enabled' => true]);

    RowSecurity::unprotectTable('rls_later_things');

    expect(rlsState('rls_later_things'))->toBe(['policies' => [], 'enabled' => false]);
})->group('pgsql');

it('is idempotent', function (): void {
    createLaterTable();

    RowSecurity::protectTable('rls_later_things');
    RowSecurity::protectTable('rls_later_things');

    expect(rlsState('rls_later_things'))->toBe(['policies' => ['organization_isolation'], 'enabled' => true]);

    RowSecurity::unprotectTable('rls_later_things');
    RowSecurity::unprotectTable('rls_later_things');

    expect(rlsState('rls_later_things')['policies'])->toBe([]);
})->group('pgsql');

it('refuses a table that is not in the current schema', function (string $name): void {
    expect(fn () => RowSecurity::protectTable($name))->toThrow(InvalidArgumentException::class, 'Unknown table')
        ->and(fn () => RowSecurity::unprotectTable($name))->toThrow(InvalidArgumentException::class, 'Unknown table');
})->with(['missing' => 'no_such_table', 'injection' => 'users"; drop table users; --'])->group('pgsql');

it('does nothing off PostgreSQL', function (): void {
    $offPostgres = DB::getDriverName() !== 'pgsql';

    expect(fn (): false => $offPostgres && RowSecurity::protectTable('no_such_table'))->not->toThrow(Throwable::class)
        ->and(fn (): false => $offPostgres && RowSecurity::unprotectTable('no_such_table'))->not->toThrow(Throwable::class);
});
