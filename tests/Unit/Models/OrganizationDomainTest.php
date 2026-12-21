<?php

declare(strict_types=1);

use App\Enums\DomainPurpose;
use App\Models\Organization;
use App\Models\OrganizationDomain;
use App\Models\User;
use App\Notifications\OrganizationDomainVerificationLost;
use Illuminate\Database\UniqueConstraintViolationException;

it('names the record to publish', function (): void {
    $domain = OrganizationDomain::factory()->make(['domain' => 'acme.com', 'verification_token' => 'tok']);

    expect($domain->recordName())->toBe('_starter-verify.acme.com')
        ->and($domain->recordValue())->toBe('starter-verify=tok');
});

it('is verified only once it has a verified timestamp', function (): void {
    expect(OrganizationDomain::factory()->make()->isVerified())->toBeFalse()
        ->and(OrganizationDomain::factory()->verified()->make()->isVerified())->toBeTrue();
});

it('belongs to an organization and remembers its creator', function (): void {
    $organization = Organization::factory()->create();
    $user = User::factory()->forOrganization($organization)->create();

    $domain = OrganizationDomain::factory()->host()->create([
        'organization_id' => $organization->id,
        'created_by_id' => $user->id,
    ]);

    expect($domain->purpose)->toBe(DomainPurpose::Host)
        ->and($domain->createdBy?->is($user))->toBeTrue()
        ->and($organization->domains()->withoutGlobalScopes()->count())->toBe(1);
});

it('lets two organizations hold the same unverified name, but only one verified', function (): void {
    $first = OrganizationDomain::factory()->create(['domain' => 'acme.com']);
    OrganizationDomain::factory()->create(['domain' => 'acme.com']);

    $first->forceFill(['verified_at' => now()])->save();

    expect(fn () => OrganizationDomain::factory()->verified()->create(['domain' => 'acme.com']))
        ->toThrow(UniqueConstraintViolationException::class);
});

it('tells a domain manager in the app that verification was lost', function (): void {
    $notification = new OrganizationDomainVerificationLost('acme.com');
    $user = User::factory()->make();

    expect($notification->via($user))->toBe(['database'])
        ->and($notification->toDatabase($user)['title'])->toContain('acme.com');
});
