<?php

declare(strict_types=1);

use App\Domains\LooksUpTxtRecords;
use App\Domains\NativeTxtLookup;
use App\Models\Organization;
use App\Models\OrganizationDomain;
use App\Models\User;
use App\Notifications\OrganizationDomainVerificationLost;
use Illuminate\Support\Facades\Notification;

beforeEach(function (): void {
    $this->organization = Organization::factory()->create();
    $this->owner = User::factory()->forOrganization($this->organization)->create();
    $this->domain = OrganizationDomain::factory()->verified()->create([
        'organization_id' => $this->organization->id,
        'domain' => 'acme.com',
        'verification_token' => 'abc',
    ]);
});

function fresh(OrganizationDomain $domain): OrganizationDomain
{
    return OrganizationDomain::withoutOrganizationScope()->findOrFail($domain->id);
}

it('keeps a domain whose record is still published and clears its failures', function (): void {
    $this->domain->forceFill(['failed_checks' => 2])->save();
    fakeTxtRecords(['_starter-verify.acme.com' => ['starter-verify=abc']]);

    $this->artisan('domains:recheck')->assertSuccessful();

    expect(fresh($this->domain)->failed_checks)->toBe(0)
        ->and(fresh($this->domain)->isVerified())->toBeTrue();
});

it('counts a miss without dropping the verification until the limit', function (): void {
    fakeTxtRecords();

    $this->artisan('domains:recheck')->assertSuccessful();

    expect(fresh($this->domain)->failed_checks)->toBe(1)
        ->and(fresh($this->domain)->isVerified())->toBeTrue();
});

it('drops the verification and tells the managers after the last allowed miss', function (): void {
    Notification::fake();
    fakeTxtRecords();
    $this->domain->forceFill(['failed_checks' => 2])->save();

    $this->artisan('domains:recheck')->assertSuccessful();

    expect(fresh($this->domain)->isVerified())->toBeFalse();
    Notification::assertSentTo($this->owner, OrganizationDomainVerificationLost::class);
});

it('skips unverified claims', function (): void {
    $claim = OrganizationDomain::factory()->create(['organization_id' => $this->organization->id]);
    fakeTxtRecords();

    $this->artisan('domains:recheck')->assertSuccessful();

    expect(fresh($claim)->failed_checks)->toBe(0)
        ->and(fresh($claim)->last_checked_at)->toBeNull();
});

it('rechecks a domain whose organization is archived instead of crashing the run', function (): void {
    Notification::fake();
    fakeTxtRecords();
    $this->domain->forceFill(['failed_checks' => 2])->save();
    $this->organization->delete();
    $other = Organization::factory()->create();
    $second = OrganizationDomain::factory()->verified()->create([
        'organization_id' => $other->id,
        'domain' => 'beta.com',
        'verification_token' => 'def',
    ]);

    $this->artisan('domains:recheck')->assertSuccessful();

    expect(fresh($this->domain)->isVerified())->toBeFalse()
        ->and(fresh($second)->failed_checks)->toBe(1);
});

it('does not count a resolver failure as a missing record', function (): void {
    $this->domain->forceFill(['failed_checks' => 2])->save();
    app()->instance(LooksUpTxtRecords::class, new NativeTxtLookup(fn (): false => false));

    $this->artisan('domains:recheck')->assertSuccessful();

    expect(fresh($this->domain)->failed_checks)->toBe(2)
        ->and(fresh($this->domain)->isVerified())->toBeTrue()
        ->and(fresh($this->domain)->last_checked_at)->not->toBeNull();
});
