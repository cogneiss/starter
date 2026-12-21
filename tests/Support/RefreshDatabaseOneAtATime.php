<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;

/**
 * RefreshDatabase, with the first schema build of each parallel worker taken one
 * worker at a time. migrate:fresh drops every table in one statement, which
 * locks each table and index, and a dozen workers doing it at once exhaust
 * PostgreSQL's shared lock table (max_locks_per_transaction at its default of 64,
 * "out of shared memory") once the schema holds around sixty tables.
 *
 * Known limit: the lock is a file in the system temp directory, so it orders the
 * workers of one machine only. Raising max_locks_per_transaction removes the need.
 */
trait RefreshDatabaseOneAtATime
{
    use RefreshDatabase {
        refreshTestDatabase as private refreshWithLaravel;
    }

    protected function refreshTestDatabase(): void
    {
        if (RefreshDatabaseState::$migrated) {
            $this->refreshWithLaravel();

            return;
        }

        $handle = fopen(sys_get_temp_dir().'/starter-schema-build.lock', 'c');

        flock($handle, LOCK_EX);

        try {
            $this->refreshWithLaravel();
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }
}
