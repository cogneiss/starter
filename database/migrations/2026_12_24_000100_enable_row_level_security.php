<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * PostgreSQL only. Every table with an organization_id column, found in
     * information_schema now so a table added by an earlier migration is
     * covered without a list here. ENABLE, not FORCE: the owner role that runs
     * migrations is unaffected, and so is any role with BYPASSRLS. The policies
     * exist whether or not DB_RLS is on, so with it off the app must connect as
     * the owner (app:doctor checks this).
     *
     * A null organization_id never matches organization_isolation, so those
     * rows are visible only under app.rls_bypass, except where a second policy
     * says what a null means:
     *  - PLATFORM_ROWS: null is a platform row (platform audit trail, an
     *    announcement for every organization). Readable and writable with
     *    nothing bound.
     *  - INSERT_ONLY_NULL: null is a row raised outside any organization (a
     *    console notification, a conversation before an organization existed).
     *    It can be written with nothing bound but is read only under bypass.
     *  - Any other nullable table (roles) stays strict: nothing writes a null
     *    there, so a null row would be a mistake, not a platform row.
     *
     * EXCLUDED tables carry organization_id but are read across organizations
     * by design, so the policy would only break them. organization_memberships
     * is the join table behind the organization switcher, the archived list,
     * the last-owner guard and account deletion; its model has no tenant scope
     * and every query on it is already narrowed by user or by organization.
     */
    private const array PLATFORM_ROWS = ['activity_log', 'announcements', 'audit_chains', 'impersonation_logs'];

    private const array EXCLUDED = ['organization_memberships'];

    private const array INSERT_ONLY_NULL = ['agent_conversations', 'notifications'];

    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        $expression = "organization_id = NULLIF(current_setting('app.organization_id', true), '')::uuid"
            ." OR current_setting('app.rls_bypass', true) = 'on'";

        // Table names come from information_schema, never from a request, and an
        // identifier cannot travel as a binding; the statements are assembled
        // here and passed in whole.
        foreach ($this->tables() as $table) {
            $statements = [
                sprintf('ALTER TABLE "%s" ENABLE ROW LEVEL SECURITY', $table),
                sprintf('DROP POLICY IF EXISTS organization_isolation ON "%s"', $table),
                sprintf('CREATE POLICY organization_isolation ON "%s" USING (%s) WITH CHECK (%s)', $table, $expression, $expression),
            ];

            if (in_array($table, self::PLATFORM_ROWS, true)) {
                $statements[] = sprintf('DROP POLICY IF EXISTS platform_rows ON "%s"', $table);
                $statements[] = sprintf('CREATE POLICY platform_rows ON "%s" USING (organization_id IS NULL) WITH CHECK (organization_id IS NULL)', $table);
            }

            if (in_array($table, self::INSERT_ONLY_NULL, true)) {
                $statements[] = sprintf('DROP POLICY IF EXISTS platform_rows ON "%s"', $table);
                $statements[] = sprintf('CREATE POLICY platform_rows ON "%s" FOR INSERT WITH CHECK (organization_id IS NULL)', $table);
            }

            foreach ($statements as $statement) {
                DB::statement($statement);
            }
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        foreach ($this->tables() as $table) {
            $statements = [
                sprintf('DROP POLICY IF EXISTS platform_rows ON "%s"', $table),
                sprintf('DROP POLICY IF EXISTS organization_isolation ON "%s"', $table),
                sprintf('ALTER TABLE "%s" DISABLE ROW LEVEL SECURITY', $table),
            ];

            foreach ($statements as $statement) {
                DB::statement($statement);
            }
        }
    }

    /**
     * @return list<string>
     */
    private function tables(): array
    {
        /** @var list<object{table_name: string}> $rows */
        $rows = DB::select(
            "select c.table_name from information_schema.columns c
             join information_schema.tables t
               on t.table_schema = c.table_schema and t.table_name = c.table_name
             where c.table_schema = current_schema()
               and c.column_name = 'organization_id'
               and t.table_type = 'BASE TABLE'
             order by c.table_name",
        );

        return array_values(array_diff(
            array_map(fn (object $row): string => $row->table_name, $rows),
            self::EXCLUDED,
        ));
    }
};
