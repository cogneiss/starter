<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Organization;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Keeps PostgreSQL row-level security in step with the bound organization.
 *
 * The `organization_isolation` policy reads two session settings:
 * `app.organization_id` (the bound organization) and `app.rls_bypass` (the
 * deliberate cross-organization escape hatch). Every method here is a no-op
 * unless the connection is PostgreSQL and `database.rls.enabled` is true, so
 * with `DB_RLS` off nothing about a request, job or command changes.
 *
 * Known limit: the settings are session-level, so a connection pool that
 * shares one session between requests needs `sync()` on every checkout. The
 * default PHP-FPM and queue-worker setup holds one connection per process.
 */
final class RowSecurity
{
    private static int $bypassDepth = 0;

    public static function enabled(): bool
    {
        return config()->boolean('database.rls.enabled') && DB::connection()->getDriverName() === 'pgsql';
    }

    public static function sync(?Organization $organization): void
    {
        if (! self::enabled()) {
            return;
        }

        self::set('app.organization_id', $organization instanceof Organization ? $organization->id : '');
    }

    /**
     * Run a callback with the policy's bypass on, restoring the previous state
     * afterwards even if the callback throws. Nested calls keep it on until the
     * outermost one returns.
     *
     * @template TReturn
     *
     * @param  Closure(): TReturn  $callback
     * @return TReturn
     */
    public static function bypass(Closure $callback): mixed
    {
        if (! self::enabled()) {
            return $callback();
        }

        self::$bypassDepth++;

        try {
            self::set('app.rls_bypass', 'on');

            return $callback();
        } finally {
            self::$bypassDepth--;

            if (self::$bypassDepth === 0) {
                self::set('app.rls_bypass', 'off');
            }
        }
    }

    /**
     * Put both session settings back to what PHP believes: the bound
     * organization, and bypass on only inside a {@see bypass()} call. A
     * transaction that rolls back reverts a setting made inside it, so the
     * database can end up disagreeing with PHP until this runs.
     */
    public static function resync(): void
    {
        if (! self::enabled()) {
            return;
        }

        self::sync(resolve(OrganizationContext::class)->get());
        self::set('app.rls_bypass', self::$bypassDepth > 0 ? 'on' : 'off');
    }

    /**
     * Forget any bypass a failed job left behind, then resync. A worker keeps
     * its process and session between jobs.
     */
    public static function reset(): void
    {
        self::$bypassDepth = 0;

        self::resync();
    }

    /**
     * Put the organization_isolation policy on a table created after
     * `2026_12_24_000100_enable_row_level_security`, which only covers the
     * tables that existed when it ran. Call it at the end of a create migration
     * for a table with an `organization_id` column. PostgreSQL only, and
     * independent of `DB_RLS`: the policies exist whether or not the app is
     * enforcing them. Safe to run twice.
     *
     * @throws InvalidArgumentException when the table is not in the current schema
     */
    public static function protectTable(string $table): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        $quoted = self::quotedTable($table);
        $expression = "organization_id = NULLIF(current_setting('app.organization_id', true), '')::uuid"
            ." OR current_setting('app.rls_bypass', true) = 'on'";

        foreach ([
            sprintf('ALTER TABLE %s ENABLE ROW LEVEL SECURITY', $quoted),
            sprintf('DROP POLICY IF EXISTS organization_isolation ON %s', $quoted),
            sprintf('CREATE POLICY organization_isolation ON %s USING (%s) WITH CHECK (%s)', $quoted, $expression, $expression),
        ] as $statement) {
            DB::statement($statement);
        }
    }

    /**
     * Reverse {@see protectTable()}: drop the policy and switch row-level
     * security off for the table. Call it from the migration's `down()` before
     * the table is dropped.
     *
     * @throws InvalidArgumentException when the table is not in the current schema
     */
    public static function unprotectTable(string $table): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        $quoted = self::quotedTable($table);

        foreach ([
            sprintf('DROP POLICY IF EXISTS organization_isolation ON %s', $quoted),
            sprintf('ALTER TABLE %s DISABLE ROW LEVEL SECURITY', $quoted),
        ] as $statement) {
            DB::statement($statement);
        }
    }

    private static function quotedTable(string $table): string
    {
        // An identifier cannot travel as a binding, so the name is proved to be
        // a real table in this schema before it is quoted into a statement.
        $exists = DB::selectOne(
            "select 1 as present from information_schema.tables
             where table_schema = current_schema() and table_name = ? and table_type = 'BASE TABLE'",
            [$table],
        ) !== null;

        throw_unless($exists, InvalidArgumentException::class, sprintf('Unknown table [%s].', $table));

        return '"'.$table.'"';
    }

    private static function set(string $name, string $value): void
    {
        try {
            DB::connection()->select('select set_config(?, ?, false)', [$name, $value]);
        } catch (QueryException $queryException) {
            // 25P02: the surrounding transaction already failed. PostgreSQL
            // reverts a SET made inside it on rollback, and a failure here
            // would only hide the error that aborted the transaction.
            throw_if($queryException->getCode() !== '25P02', $queryException);
        }
    }
}
