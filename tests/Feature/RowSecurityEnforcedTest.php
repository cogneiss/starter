<?php

declare(strict_types=1);

use App\Actions\CreateOrganization;
use App\Actions\DecideWaitlistEntry;
use App\Actions\DeleteAccount;
use App\Actions\SeedOrganizationRoles;
use App\Actions\UpdatePlatformSettings;
use App\Enums\SignupMode;
use App\Enums\WaitlistStatus;
use App\Exceptions\LastActiveOwnerException;
use App\Jobs\BuildGdprExport;
use App\Models\Activity;
use App\Models\AuditChain;
use App\Models\OnboardingProgress;
use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\OrganizationMembership;
use App\Models\SupportAccessGrant;
use App\Models\User;
use App\Models\WaitlistEntry;
use App\Models\WebhookEndpoint;
use App\Support\OrganizationContext;
use App\Support\RowSecurity;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * The policies exercised the way production uses them: every query runs as the
 * role starter_rls_probe, which owns nothing, with DB_RLS on. The role is
 * cluster-wide and created once as a superuser; the test skips when it is absent
 * or the test database user cannot take it on. RowSecurityTest holds the policy
 * itself, this file the application on top of it.
 */
beforeEach(function (): void {
    $unavailable = null;

    if (DB::getDriverName() !== 'pgsql') {
        $unavailable = 'Row-level security is PostgreSQL only.';
    } elseif (DB::selectOne("select 1 as present from pg_roles where rolname = 'starter_rls_probe'") === null) {
        $unavailable = 'Create the role once as a superuser: CREATE ROLE starter_rls_probe NOLOGIN; GRANT starter_rls_probe TO <test user>;';
    } elseif (! DB::selectOne("select pg_has_role(current_user, 'starter_rls_probe', 'member') as member")->member) {
        $unavailable = 'The test database user is not a member of starter_rls_probe: GRANT starter_rls_probe TO <test user>;';
    }

    if ($unavailable !== null) {
        $this->markTestSkipped($unavailable);
    }

    $this->orgA = Organization::factory()->create();
    $this->orgB = Organization::factory()->create();
    $this->user = User::factory()->forOrganization($this->orgA)->create();
    $this->admin = User::factory()->superAdmin()->create();

    WebhookEndpoint::factory()->create(['organization_id' => $this->orgA->id]);
    WebhookEndpoint::factory()->create(['organization_id' => $this->orgB->id]);

    resolve(OrganizationContext::class)->forget();
})->group('pgsql');

afterEach(function (): void {
    config()->set('database.rls.enabled', false);
});

/**
 * Turn the feature on and become the role that owns nothing.
 */
function enforceRowSecurity(): void
{
    config()->set('database.rls.enabled', true);

    DB::statement('GRANT SELECT, INSERT, UPDATE, DELETE ON ALL TABLES IN SCHEMA public TO starter_rls_probe');
    DB::statement('GRANT USAGE, SELECT ON ALL SEQUENCES IN SCHEMA public TO starter_rls_probe');
    DB::statement('SET LOCAL ROLE starter_rls_probe');

    expect(DB::selectOne('select current_user as u')->u)->toBe('starter_rls_probe');

    RowSecurity::reset();
}

function bypassSetting(): ?string
{
    return DB::selectOne("select current_setting('app.rls_bypass', true) as v")->v;
}

function organizationSetting(): ?string
{
    return DB::selectOne("select current_setting('app.organization_id', true) as v")->v;
}

it('binds the organization of a member who opens the dashboard', function (): void {
    enforceRowSecurity();

    $this->withoutVite()->actingAs($this->user)->get('/dashboard')->assertOk();

    expect(resolve(OrganizationContext::class)->id())->toBe($this->orgA->id)
        ->and(organizationSetting())->toBe($this->orgA->id);
});

it('does not bind an organization the user is not a member of', function (): void {
    enforceRowSecurity();

    $this->user->forceFill(['current_organization_id' => $this->orgB->id])->save();

    expect($this->user->belongsToOrganization($this->orgB))->toBeFalse()
        ->and($this->user->belongsToOrganization($this->orgA))->toBeTrue();
});

it('creates an organization and its membership with nothing bound', function (): void {
    enforceRowSecurity();

    $organization = resolve(CreateOrganization::class)->handle($this->user, 'Fresh Co');

    expect($this->user->belongsToOrganization($organization))->toBeTrue()
        ->and(resolve(OrganizationContext::class)->has())->toBeFalse();
});

it('creates an organization over HTTP', function (): void {
    enforceRowSecurity();

    $this->actingAs($this->user)->post('/organizations', ['name' => 'Posted Co'])->assertRedirect();

    expect(Organization::query()->where('name', 'Posted Co')->exists())->toBeTrue();
});

it('writes a platform audit entry with nothing bound', function (): void {
    enforceRowSecurity();

    Activity::query()->create(['organization_id' => null, 'log_name' => 'admin', 'description' => 'platform event']);

    expect(AuditChain::query()->whereNull('organization_id')->exists())->toBeTrue()
        ->and(Activity::query()->withoutGlobalScopes()->where('description', 'platform event')->exists())->toBeTrue();
});

it('audits a platform setting change and a waitlist decision with nothing bound', function (): void {
    enforceRowSecurity();

    resolve(UpdatePlatformSettings::class)->handle($this->admin, SignupMode::InviteOnly, true, '');

    $entry = WaitlistEntry::factory()->create();
    resolve(DecideWaitlistEntry::class)->handle($this->admin, $entry, WaitlistStatus::Rejected);

    expect(Activity::query()->withoutGlobalScopes()->where('description', 'rejected waitlist entry')->exists())->toBeTrue();
});

it('still hides a null-organization role and a tenant row from another organization', function (): void {
    enforceRowSecurity();

    resolve(OrganizationContext::class)->set($this->orgA);

    expect(DB::table('webhook_endpoints')->pluck('organization_id')->all())->toBe([$this->orgA->id])
        ->and(fn () => DB::table('roles')->insert(['name' => 'ghost', 'guard_name' => 'web', 'organization_id' => null]))
        ->toThrow(Exception::class, 'row-level security');
});

it('allows a notification raised outside an organization to be written but not read', function (): void {
    enforceRowSecurity();

    DB::table('notifications')->insert([
        'id' => (string) Str::uuid(),
        'type' => 'x',
        'notifiable_type' => 'user',
        'notifiable_id' => $this->user->id,
        'data' => '{}',
        'organization_id' => null,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(DB::table('notifications')->whereNull('organization_id')->count())->toBe(0);
});

it('leaves bypass off when turning it on throws', function (): void {
    enforceRowSecurity();

    $fail = true;
    DB::connection()->beforeExecuting(function (string $sql, array $bindings) use (&$fail): void {
        if ($fail && str_contains($sql, 'set_config') && ($bindings[1] ?? null) === 'on') {
            $fail = false;

            throw new RuntimeException('simulated connection error');
        }
    });

    expect(fn () => RowSecurity::bypass(fn (): null => null))->toThrow(RuntimeException::class);

    RowSecurity::bypass(fn (): null => null);

    expect(bypassSetting())->toBe('off');

    resolve(OrganizationContext::class)->set($this->orgA);

    expect(DB::table('webhook_endpoints')->pluck('organization_id')->all())->toBe([$this->orgA->id]);
});

it('does not mask the original error when the transaction has already failed', function (): void {
    enforceRowSecurity();

    DB::beginTransaction();

    try {
        DB::select('select 1/0');
    } catch (QueryException $queryException) {
        expect($queryException->getCode())->toBe('22012');
    }

    // The transaction is aborted now: the next statement answers 25P02.
    expect(fn () => DB::select('select 1'))->toThrow(fn (QueryException $e): bool => $e->getCode() === '25P02');

    RowSecurity::resync();

    DB::rollBack();

    expect(bypassSetting())->toBe('off');
});

it('rethrows a database error from a session setting that is not a failed transaction', function (): void {
    enforceRowSecurity();

    DB::connection()->beforeExecuting(function (string $sql): void {
        if (str_contains($sql, 'set_config')) {
            $pdo = new PDOException('permission denied');
            new ReflectionProperty(Exception::class, 'code')->setValue($pdo, '42501');

            throw new QueryException('pgsql', $sql, [], $pdo);
        }
    });

    expect(fn () => RowSecurity::resync())->toThrow(fn (QueryException $e): bool => $e->getCode() === '42501');
});

it('clears a bypass a failed job left on', function (): void {
    enforceRowSecurity();

    DB::select("select set_config('app.rls_bypass', 'on', false)");
    RowSecurity::reset();

    expect(bypassSetting())->toBe('off');
});

it('keeps the session settings in step with PHP after a rollback', function (): void {
    enforceRowSecurity();

    $context = resolve(OrganizationContext::class);
    $context->set($this->orgA);

    try {
        DB::transaction(function () use ($context): void {
            $context->forget();

            throw new RuntimeException('abort');
        });
    } catch (RuntimeException) {
    }

    expect($context->id())->toBeNull()
        ->and(organizationSetting())->toBe('');
});

it('keeps bypass on after a rollback inside a bypass', function (): void {
    enforceRowSecurity();

    RowSecurity::bypass(function (): void {
        try {
            DB::transaction(function (): void {
                throw new RuntimeException('abort');
            });
        } catch (RuntimeException) {
        }

        expect(bypassSetting())->toBe('on');
    });

    expect(bypassSetting())->toBe('off');
});

it('finds a support access grant across the policy', function (): void {
    SupportAccessGrant::factory()->create(['organization_id' => $this->orgA->id]);

    enforceRowSecurity();

    expect(SupportAccessGrant::activeFor($this->orgA->id))->not->toBeNull();
});

/**
 * @return array{name: string, ok: bool}
 */
function rowSecurityDoctorCheck(): array
{
    Process::fake(['*' => Process::result()]);

    Artisan::call('app:doctor', ['--json' => true]);

    $checks = json_decode(Artisan::output(), true)['checks'];

    return collect($checks)->firstWhere('name', 'Row-level security role');
}

it('passes the doctor check when row security is on and the role owns nothing', function (): void {
    enforceRowSecurity();

    expect(rowSecurityDoctorCheck()['ok'])->toBeTrue();
});

it('fails the doctor check when row security is on and the role skips the policies', function (): void {
    config()->set('database.rls.enabled', true);

    expect(rowSecurityDoctorCheck()['ok'])->toBeFalse();
});

it('fails the doctor check when row security is off and the role is subject to the policies', function (): void {
    enforceRowSecurity();
    config()->set('database.rls.enabled', false);

    expect(rowSecurityDoctorCheck()['ok'])->toBeFalse();
});

it('passes the doctor check when row security is off and the role skips the policies', function (): void {
    expect(rowSecurityDoctorCheck()['ok'])->toBeTrue();
});

/**
 * Memberships are the join table the app reads across organizations, so they
 * stay outside the policy. Each test below acts as a person whose request
 * binds one organization while the code needs another.
 */
it('lists every organization the member belongs to in the switcher', function (): void {
    OrganizationMembership::factory()->create(['organization_id' => $this->orgB->id, 'user_id' => $this->user->id]);

    enforceRowSecurity();

    $this->withoutVite()->actingAs($this->user)->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('organizations', 2));
});

it('lists and restores an archived organization while another is bound', function (): void {
    $archived = Organization::factory()->create();
    $owner = User::factory()->forOrganization($archived)->create();
    OrganizationMembership::factory()->create(['organization_id' => $this->orgA->id, 'user_id' => $owner->id]);
    $owner->forceFill(['current_organization_id' => $this->orgA->id])->save();
    $archived->forceFill(['deleted_at' => now()->subDay()])->save();

    enforceRowSecurity();

    $this->withoutVite()->actingAs($owner)->get(route('organization-archived.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('organizations', 1));

    $this->actingAs($owner)->patch(route('organization-archived.update', $archived->id))
        ->assertRedirectToRoute('organization-archived.index');

    expect($archived->refresh()->trashed())->toBeFalse();
});

it('moves a member who leaves to their next organization', function (): void {
    $left = Organization::factory()->create();
    User::factory()->forOrganization($left)->create();
    $member = User::factory()->forOrganization($this->orgA, 'Owner')->create();
    OrganizationMembership::factory()->create(['organization_id' => $left->id, 'user_id' => $member->id]);
    User::factory()->forOrganization($this->orgA)->create();
    $member->forceFill(['current_organization_id' => $left->id])->save();
    resolve(OrganizationContext::class)->runAs($left, fn () => $member->assignRole('Member'));

    enforceRowSecurity();

    $this->actingAs($member)->post(route('organization-leave.store'), ['password' => 'password'])->assertRedirectToRoute('dashboard');

    expect($member->fresh()->current_organization_id)->toBe($this->orgA->id);
});

it('refuses to delete an account that is the only owner of another organization', function (): void {
    $solo = Organization::factory()->create();
    $person = User::factory()->forOrganization($solo)->create();
    OrganizationMembership::factory()->create(['organization_id' => $this->orgA->id, 'user_id' => $person->id]);
    $person->forceFill(['current_organization_id' => $this->orgA->id])->save();

    enforceRowSecurity();
    resolve(OrganizationContext::class)->set($this->orgA);

    expect(fn () => resolve(DeleteAccount::class)->handle($person))->toThrow(LastActiveOwnerException::class)
        ->and($person->fresh()->trashed())->toBeFalse();
});

it('anonymises an account and audits every organization it belonged to', function (): void {
    $person = User::factory()->forOrganization($this->orgA, 'Owner')->create();
    User::factory()->forOrganization($this->orgA)->create();
    User::factory()->forOrganization($this->orgB)->create();
    OrganizationMembership::factory()->create(['organization_id' => $this->orgB->id, 'user_id' => $person->id]);

    enforceRowSecurity();

    resolve(DeleteAccount::class)->handle($person);

    $audited = RowSecurity::bypass(fn (): array => Activity::query()->withoutGlobalScopes()->where('event', 'anonymised')->pluck('organization_id')->all());

    expect($audited)->toContain($this->orgA->id, $this->orgB->id)
        ->and($person->fresh()->trashed())->toBeTrue();
});

it('accepts an invitation with nothing bound', function (): void {
    $invited = Organization::factory()->create();
    resolve(SeedOrganizationRoles::class)->handle($invited);
    OrganizationInvitation::factory()->create([
        'organization_id' => $invited->id,
        'email' => $this->user->email,
        'role' => 'Member',
        'token' => hash('sha256', 'raw-token'),
    ]);

    enforceRowSecurity();

    $this->actingAs($this->user)
        ->post(route('organization-invitation-acceptance.update', ['token' => 'raw-token']), ['_friction' => frictionToken()])
        ->assertRedirectToRoute('dashboard');

    expect($this->user->belongsToOrganization($invited))->toBeTrue()
        ->and(RowSecurity::bypass(fn (): bool => OrganizationInvitation::withoutOrganizationScope()->where('organization_id', $invited->id)->whereNotNull('accepted_at')->exists()))->toBeTrue();
});

it("exports a person's rows from every organization", function (): void {
    Storage::fake('local');
    OrganizationMembership::factory()->create(['organization_id' => $this->orgB->id, 'user_id' => $this->user->id]);
    OnboardingProgress::factory()->skipped()->create(['organization_id' => $this->orgB->id, 'user_id' => $this->user->id]);

    enforceRowSecurity();
    resolve(OrganizationContext::class)->set($this->orgA);

    new BuildGdprExport($this->user->id)->handle();

    $zip = new ZipArchive();
    $zip->open(Storage::disk('local')->path(Storage::disk('local')->files("gdpr/{$this->user->id}")[0]));

    $organizations = collect(json_decode((string) $zip->getFromName('tables/onboarding_progress.json'), true))->pluck('organization_id')->all();

    expect($organizations)->toContain($this->orgA->id, $this->orgB->id)
        ->and(json_decode((string) $zip->getFromName('tables/organization_memberships.json'), true))->toHaveCount(2);
});
