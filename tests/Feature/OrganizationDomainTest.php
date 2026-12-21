<?php

declare(strict_types=1);

use App\Domains\LooksUpTxtRecords;
use App\Domains\NativeTxtLookup;
use App\Enums\DomainPurpose;
use App\Models\Activity;
use App\Models\Organization;
use App\Models\OrganizationDomain;
use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Testing\AssertableInertia;

beforeEach(function (): void {
    $this->organization = Organization::factory()->create();
    $this->owner = User::factory()->forOrganization($this->organization)->create();
    $this->records = fakeTxtRecords();
});

function domainOf(Organization $organization, array $attributes = []): OrganizationDomain
{
    return OrganizationDomain::factory()->create(['organization_id' => $organization->id, ...$attributes]);
}

it('lists the claims with the record to publish', function (): void {
    domainOf($this->organization, ['domain' => 'acme.com', 'verification_token' => 'tok']);

    $this->actingAs($this->owner)
        ->get(route('organization-domain.index'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->component('organization-domain/index')
            ->where('domains.0.domain', 'acme.com')
            ->where('domains.0.verified', false)
            ->where('domains.0.recordName', '_starter-verify.acme.com')
            ->where('domains.0.recordValue', 'starter-verify=tok'));
});

it('adds an unverified claim, normalised, with a token and the creator', function (): void {
    $this->actingAs($this->owner)
        ->post(route('organization-domain.store'), ['domain' => ' Acme.COM. ', 'purpose' => 'email'])
        ->assertRedirect(route('organization-domain.index'));

    $domain = OrganizationDomain::withoutOrganizationScope()->sole();

    expect($domain->domain)->toBe('acme.com')
        ->and($domain->purpose)->toBe(DomainPurpose::Email)
        ->and($domain->isVerified())->toBeFalse()
        ->and($domain->organization_id)->toBe($this->organization->id)
        ->and($domain->created_by_id)->toBe($this->owner->id)
        ->and(mb_strlen($domain->verification_token))->toBe(40);
});

it('refuses a name that is not a plain host, is ours, or is a public provider', function (string $name, string $purpose): void {
    $this->actingAs($this->owner)
        ->post(route('organization-domain.store'), ['domain' => $name, 'purpose' => $purpose])
        ->assertSessionHasErrors('domain');

    expect(OrganizationDomain::withoutOrganizationScope()->exists())->toBeFalse();
})->with([
    'url' => ['https://acme.com/x', 'email'],
    'ip' => ['10.1.2.3', 'host'],
    'gmail' => ['gmail.com', 'email'],
]);

it('refuses the application host and anything under it', function (string $prefix): void {
    $apex = parse_url(config()->string('app.url'), PHP_URL_HOST);

    $this->actingAs($this->owner)
        ->post(route('organization-domain.store'), ['domain' => $prefix.$apex, 'purpose' => 'host'])
        ->assertSessionHasErrors('domain');
})->with(['', 'evil.']);

it('refuses a configured extra apex host and anything under it', function (string $domain): void {
    config(['organizations.apex_hosts' => ['marketing.example']]);

    $this->actingAs($this->owner)
        ->post(route('organization-domain.store'), ['domain' => $domain, 'purpose' => 'host'])
        ->assertSessionHasErrors('domain');
})->with(['marketing.example', 'evil.marketing.example']);

it('allows a public provider as a host and refuses a repeat claim', function (): void {
    $this->actingAs($this->owner)
        ->post(route('organization-domain.store'), ['domain' => 'gmail.com', 'purpose' => 'host'])
        ->assertSessionHasNoErrors();

    $this->actingAs($this->owner)
        ->post(route('organization-domain.store'), ['domain' => 'gmail.com', 'purpose' => 'host'])
        ->assertSessionHasErrors('domain');
});

it('rejects a missing or unknown purpose', function (): void {
    $this->actingAs($this->owner)
        ->post(route('organization-domain.store'), ['domain' => 'acme.com', 'purpose' => 'nope'])
        ->assertSessionHasErrors('purpose');
});

it('lets two organizations claim the same name unverified', function (): void {
    domainOf(Organization::factory()->create(), ['domain' => 'acme.com']);

    $this->actingAs($this->owner)
        ->post(route('organization-domain.store'), ['domain' => 'acme.com', 'purpose' => 'email'])
        ->assertSessionHasNoErrors();

    expect(OrganizationDomain::withoutOrganizationScope()->count())->toBe(2);
});

it('verifies when the record is published', function (): void {
    $domain = domainOf($this->organization, ['domain' => 'acme.com', 'verification_token' => 'abc']);
    $this->records['_starter-verify.acme.com'] = ['starter-verify=abc'];

    $this->actingAs($this->owner)
        ->post(route('organization-domain.verify', $domain))
        ->assertRedirect(route('organization-domain.index'))
        ->assertSessionHasNoErrors();

    $domain = $domain->fresh();

    expect($domain->isVerified())->toBeTrue()
        ->and($domain->last_checked_at)->not->toBeNull();
});

it('answers a missing record with the generic message and stamps the check', function (): void {
    $domain = domainOf($this->organization, ['domain' => 'acme.com']);

    $this->actingAs($this->owner)
        ->post(route('organization-domain.verify', $domain))
        ->assertSessionHasErrors(['domain' => __('ui.organization_domains.verify_failed')]);

    expect($domain->fresh()->isVerified())->toBeFalse()
        ->and($domain->fresh()->last_checked_at)->not->toBeNull();
});

it('answers a resolver failure with the generic message instead of an error page', function (): void {
    $domain = domainOf($this->organization, ['domain' => 'acme.com']);
    app()->instance(LooksUpTxtRecords::class, new NativeTxtLookup(fn (): false => false));

    $this->actingAs($this->owner)
        ->post(route('organization-domain.verify', $domain))
        ->assertSessionHasErrors(['domain' => __('ui.organization_domains.verify_failed')]);

    expect($domain->fresh()->isVerified())->toBeFalse();
});

it('answers a name another organization holds with the same message', function (): void {
    domainOf(Organization::factory()->create(), ['domain' => 'acme.com'])
        ->forceFill(['verified_at' => now()])->save();

    $domain = domainOf($this->organization, ['domain' => 'acme.com', 'verification_token' => 'abc']);
    $this->records['_starter-verify.acme.com'] = ['starter-verify=abc'];

    $this->actingAs($this->owner)
        ->post(route('organization-domain.verify', $domain))
        ->assertSessionHasErrors(['domain' => __('ui.organization_domains.verify_failed')]);

    expect($domain->fresh()->isVerified())->toBeFalse();
});

it('loses the race cleanly when the unique index refuses the stamp', function (): void {
    $domain = domainOf($this->organization, ['domain' => 'acme.com', 'verification_token' => 'abc']);
    $this->records['_starter-verify.acme.com'] = ['starter-verify=abc'];

    // The rival verifies between this organization's check and its write.
    OrganizationDomain::saving(function (OrganizationDomain $saving) use ($domain): void {
        if ($saving->is($domain) && $saving->verified_at !== null) {
            OrganizationDomain::withoutEvents(fn () => OrganizationDomain::factory()->verified()->create([
                'domain' => 'acme.com',
                'purpose' => DomainPurpose::Email,
            ]));
        }
    });

    $this->actingAs($this->owner)
        ->post(route('organization-domain.verify', $domain))
        ->assertSessionHasErrors(['domain' => __('ui.organization_domains.verify_failed')]);

    expect($domain->fresh()->isVerified())->toBeFalse();
});

it('does not look the record up again for a verified domain', function (): void {
    $domain = OrganizationDomain::factory()->verified()->create(['organization_id' => $this->organization->id]);

    $this->actingAs($this->owner)
        ->post(route('organization-domain.verify', $domain))
        ->assertSessionHasNoErrors();
});

it('limits verification attempts per organization', function (): void {
    $domain = domainOf($this->organization, ['domain' => 'acme.com']);
    RateLimiter::clear('domain-verify:'.$this->organization->id);

    foreach (range(1, 10) as $attempt) {
        $this->actingAs($this->owner)->post(route('organization-domain.verify', $domain));
    }

    $this->actingAs($this->owner)
        ->post(route('organization-domain.verify', $domain))
        ->assertStatus(429);
});

it('removes a claim', function (): void {
    $domain = domainOf($this->organization);

    $this->actingAs($this->owner)
        ->delete(route('organization-domain.destroy', $domain))
        ->assertRedirect(route('organization-domain.index'));

    expect(OrganizationDomain::withoutOrganizationScope()->exists())->toBeFalse();
});

it('treats another organization domain as missing', function (): void {
    $foreign = domainOf(Organization::factory()->create());

    $this->actingAs($this->owner)->post(route('organization-domain.verify', $foreign))->assertNotFound();
    $this->actingAs($this->owner)->delete(route('organization-domain.destroy', $foreign))->assertNotFound();

    expect(OrganizationDomain::withoutOrganizationScope()->whereKey($foreign->id)->exists())->toBeTrue();
});

it('forbids a member without the permission and a guest', function (): void {
    $member = User::factory()->forOrganization($this->organization, 'Member')->create();
    $domain = domainOf($this->organization);

    $this->actingAs($member)->get(route('organization-domain.index'))->assertForbidden();
    $this->actingAs($member)->post(route('organization-domain.store'), ['domain' => 'acme.com', 'purpose' => 'email'])->assertForbidden();
    $this->actingAs($member)->post(route('organization-domain.verify', $domain))->assertForbidden();
    $this->actingAs($member)->delete(route('organization-domain.destroy', $domain))->assertForbidden();

    auth()->logout();
    $this->get(route('organization-domain.index'))->assertRedirect();
});

it('audits add, verify and remove without the token', function (): void {
    $domain = domainOf($this->organization, ['domain' => 'acme.com', 'verification_token' => 'secrettokenvalue']);
    $this->records['_starter-verify.acme.com'] = ['starter-verify=secrettokenvalue'];

    $this->actingAs($this->owner)->post(route('organization-domain.verify', $domain));
    $this->actingAs($this->owner)->delete(route('organization-domain.destroy', $domain));

    $rows = Activity::query()->where('subject_id', $domain->id)->get();

    expect($rows->pluck('event')->all())->toContain('created', 'updated', 'deleted')
        ->and(json_encode($rows->pluck('properties')))->not->toContain('secrettokenvalue');
});

it('accepts a claim when the application url has no host to protect', function (): void {
    config(['app.url' => '']);

    $this->actingAs($this->owner)
        ->post(route('organization-domain.store'), ['domain' => 'acme.com', 'purpose' => 'email'])
        ->assertSessionHasNoErrors();
});
