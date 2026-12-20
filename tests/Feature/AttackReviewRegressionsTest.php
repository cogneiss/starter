<?php

declare(strict_types=1);

use App\Auth\Contracts\OrganizationResolver;
use App\Auth\Resolvers\SubdomainOrganizationResolver;
use App\Enums\OrganizationExportStatus;
use App\Jobs\BuildOrganizationExport;
use App\Models\ImpersonationLog;
use App\Models\Organization;
use App\Models\OrganizationExport;
use App\Models\SupportAccessGrant;
use App\Models\User;
use App\Support\Impersonation;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

beforeEach(function (): void {
    config()->set('features.defaults.impersonation-enabled', true);
    config()->set('impersonation.require_customer_grant', true);
});

it('refuses the organization export download to impersonating staff', function (): void {
    Storage::fake('local');
    $organization = Organization::factory()->create();
    $owner = User::factory()->forOrganization($organization)->create();
    $admin = User::factory()->superAdmin()->create();
    $grant = SupportAccessGrant::factory()->create(['organization_id' => $organization->id]);
    $log = ImpersonationLog::factory()->create([
        'impersonator_user_id' => $admin->id,
        'impersonated_user_id' => $owner->id,
        'organization_id' => $organization->id,
        'support_access_grant_id' => $grant->id,
    ]);
    Storage::disk('local')->put('organization-exports/x.zip', 'zip');
    $export = OrganizationExport::factory()->ready()->create([
        'organization_id' => $organization->id,
        'requested_by_id' => $owner->id,
        'path' => 'organization-exports/x.zip',
    ]);
    $url = URL::temporarySignedRoute('organization-export.download', now()->addMinutes(30), ['export' => $export->id]);

    $this->actingAs($owner)
        ->withSession([Impersonation::USER_KEY => $admin->id, Impersonation::LOG_KEY => $log->id])
        ->get($url)
        ->assertForbidden();

});

it('still serves the organization export download to the owner outside impersonation', function (): void {
    Storage::fake('local');
    $organization = Organization::factory()->create();
    $owner = User::factory()->forOrganization($organization)->create();
    Storage::disk('local')->put('organization-exports/x.zip', 'zip');
    $export = OrganizationExport::factory()->ready()->create([
        'organization_id' => $organization->id,
        'requested_by_id' => $owner->id,
        'path' => 'organization-exports/x.zip',
    ]);
    $url = URL::temporarySignedRoute('organization-export.download', now()->addMinutes(30), ['export' => $export->id]);

    $this->actingAs($owner)->get($url)->assertOk();
});

it('ends an impersonation that reaches an organization the grant does not cover', function (): void {
    config()->set('app.url', 'http://app.test');
    app()->bind(OrganizationResolver::class, SubdomainOrganizationResolver::class);

    $a = Organization::factory()->create();
    $b = Organization::factory()->create();
    $target = User::factory()->forOrganization($b)->forOrganization($a)->create();
    expect($target->fresh()->current_organization_id)->toBe($a->id);

    $admin = User::factory()->superAdmin()->create();
    $grant = SupportAccessGrant::factory()->create(['organization_id' => $a->id]);
    $log = ImpersonationLog::factory()->create([
        'impersonator_user_id' => $admin->id,
        'impersonated_user_id' => $target->id,
        'organization_id' => $a->id,
        'support_access_grant_id' => $grant->id,
    ]);
    $session = [Impersonation::USER_KEY => $admin->id, Impersonation::LOG_KEY => $log->id];

    $this->actingAs($target)->withSession($session)
        ->get('http://'.$b->slug.'.app.test/dashboard')
        ->assertRedirectToRoute('dashboard')
        ->assertSessionMissing(Impersonation::USER_KEY);
});

it('keeps an impersonation inside the organization the grant covers', function (): void {
    config()->set('app.url', 'http://app.test');
    app()->bind(OrganizationResolver::class, SubdomainOrganizationResolver::class);

    $a = Organization::factory()->create();
    $target = User::factory()->forOrganization($a)->create();
    $admin = User::factory()->superAdmin()->create();
    $grant = SupportAccessGrant::factory()->create(['organization_id' => $a->id]);
    $log = ImpersonationLog::factory()->create([
        'impersonator_user_id' => $admin->id,
        'impersonated_user_id' => $target->id,
        'organization_id' => $a->id,
        'support_access_grant_id' => $grant->id,
    ]);
    $session = [Impersonation::USER_KEY => $admin->id, Impersonation::LOG_KEY => $log->id];

    $this->actingAs($target)->withSession($session)
        ->get('http://'.$a->slug.'.app.test/dashboard')
        ->assertOk()
        ->assertSessionHas(Impersonation::USER_KEY);
});

it('marks an export failed when the worker gives up on the job', function (): void {
    $export = OrganizationExport::factory()->building()->create();

    new BuildOrganizationExport($export->organization_id, $export->id)->failed(new RuntimeException('timeout'));

    $fresh = OrganizationExport::withoutOrganizationScope()->findOrFail($export->id);

    expect($fresh->status)->toBe(OrganizationExportStatus::Failed)
        ->and($fresh->failure_reason)->toBe('organization_export.failed');
});

it('fails exports stuck in pending or building past the stale threshold on prune', function (): void {
    config()->set('organizations.export_stale_after_minutes', 120);

    $stuck = OrganizationExport::factory()->building()->create();
    $stuckPending = OrganizationExport::factory()->create();
    $fresh = OrganizationExport::factory()->building()->create();

    $this->travel(3)->hours();
    $fresh->forceFill(['updated_at' => now()])->save();

    $this->artisan('organizations:prune-exports')->assertSuccessful();

    $status = fn (OrganizationExport $e): OrganizationExportStatus => OrganizationExport::withoutOrganizationScope()->findOrFail($e->id)->status;

    expect($status($stuck))->toBe(OrganizationExportStatus::Failed)
        ->and($status($stuckPending))->toBe(OrganizationExportStatus::Failed)
        ->and($status($fresh))->toBe(OrganizationExportStatus::Building);
});

it('requires a customer grant unless the flag is plainly false', function (): void {
    $read = function (?string $value): bool {
        $previous = getenv('IMPERSONATION_REQUIRE_CUSTOMER_GRANT');
        $value === null ? putenv('IMPERSONATION_REQUIRE_CUSTOMER_GRANT') : putenv('IMPERSONATION_REQUIRE_CUSTOMER_GRANT='.$value);
        $_ENV['IMPERSONATION_REQUIRE_CUSTOMER_GRANT'] = $_SERVER['IMPERSONATION_REQUIRE_CUSTOMER_GRANT'] = $value;

        try {
            return (bool) (require base_path('config/impersonation.php'))['require_customer_grant'];
        } finally {
            $previous === false ? putenv('IMPERSONATION_REQUIRE_CUSTOMER_GRANT') : putenv('IMPERSONATION_REQUIRE_CUSTOMER_GRANT='.$previous);
            unset($_ENV['IMPERSONATION_REQUIRE_CUSTOMER_GRANT'], $_SERVER['IMPERSONATION_REQUIRE_CUSTOMER_GRANT']);
        }
    };

    expect($read('false'))->toBeFalse()
        ->and($read('treu'))->toBeTrue()
        ->and($read(''))->toBeTrue()
        ->and($read('true'))->toBeTrue();
});
