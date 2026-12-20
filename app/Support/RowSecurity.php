<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Organization;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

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
