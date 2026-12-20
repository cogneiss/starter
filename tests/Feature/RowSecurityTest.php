<?php

declare(strict_types=1);

use App\Models\Organization;
use App\Models\WebhookEndpoint;
use App\Support\RowSecurity;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The policy is exercised as a role that owns nothing: the NOLOGIN role
 * starter_rls_probe, taken on with SET LOCAL ROLE inside the test transaction,
 * which also rolls the grants back. The role is cluster-wide: the test creates
 * it when the database user may, and skips when it may not and the role is absent.
 */
beforeEach(function (): void {
    $unavailable = null;

    if (DB::getDriverName() !== 'pgsql') {
        $unavailable = 'Row-level security is PostgreSQL only.';
    } elseif (! probeRoleExists()) {
        $unavailable = 'Create the role once as a superuser: CREATE ROLE starter_rls_probe NOLOGIN; GRANT starter_rls_probe TO <test user>;';
    } elseif (! DB::selectOne("select pg_has_role(current_user, 'starter_rls_probe', 'member') as member")->member) {
        $unavailable = 'The test database user is not a member of starter_rls_probe: GRANT starter_rls_probe TO <test user>;';
    }

    if ($unavailable !== null) {
        $this->markTestSkipped($unavailable);
    }

    $this->orgA = Organization::factory()->create();
    $this->orgB = Organization::factory()->create();

    foreach ([$this->orgA, $this->orgB] as $organization) {
        WebhookEndpoint::factory()->create(['organization_id' => $organization->id]);
    }

    DB::statement('GRANT SELECT, INSERT ON webhook_endpoints TO starter_rls_probe');
    DB::statement('SET LOCAL ROLE starter_rls_probe');
})->group('pgsql');

/**
 * The role is cluster-wide: create it when the database user may.
 */
function probeRoleExists(): bool
{
    if (DB::selectOne("select 1 as present from pg_roles where rolname = 'starter_rls_probe'") !== null) {
        return true;
    }

    try {
        DB::statement('CREATE ROLE starter_rls_probe NOLOGIN');
    } catch (QueryException) {
        return false;
    }

    return true;
}

function probeOrganization(string $id): void
{
    DB::select("select set_config('app.organization_id', ?, true)", [$id]);
}

it('returns no row of another organization', function (): void {
    probeOrganization($this->orgA->id);

    expect(DB::table('webhook_endpoints')->where('organization_id', $this->orgB->id)->count())->toBe(0)
        ->and(DB::table('webhook_endpoints')->pluck('organization_id')->all())->toBe([$this->orgA->id]);
});

it('returns nothing when no organization is bound', function (): void {
    expect(DB::table('webhook_endpoints')->count())->toBe(0);
});

it('refuses an insert for another organization', function (): void {
    probeOrganization($this->orgA->id);

    $row = (array) DB::table('webhook_endpoints')->first();
    $row['id'] = (string) Str::uuid();
    $row['organization_id'] = $this->orgB->id;

    expect(fn () => DB::table('webhook_endpoints')->insert($row))->toThrow(QueryException::class, 'row-level security');
});

it('sees every organization under the bypass setting', function (): void {
    DB::select("select set_config('app.rls_bypass', 'on', true)");

    expect(DB::table('webhook_endpoints')->count())->toBe(2);
});

it('does nothing while row security is off', function (): void {
    config()->set('database.rls.enabled', false);

    RowSecurity::sync($this->orgA);

    expect(DB::selectOne("select current_setting('app.organization_id', true) as v")->v)->toBeIn([null, '']);
});
