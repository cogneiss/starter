<?php

declare(strict_types=1);

use App\Actions\RemoveOrganizationDomain;
use App\Auth\Resolvers\DomainOrganizationResolver;
use App\Models\Organization;
use App\Models\OrganizationDomain;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

beforeEach(function (): void {
    config()->set('app.url', 'http://starter.test');
    config()->set('organizations.apex_hosts', []);
    config()->set('organizations.resolver', 'domain');
    Cache::flush();

    $this->organization = Organization::factory()->create(['slug' => 'acme']);
    $this->member = User::factory()->forOrganization($this->organization)->create();
});

function hostRequest(?User $user, string $url): Request
{
    $request = Request::create($url);
    $request->setUserResolver(fn (): ?User => $user);

    return $request;
}

function hostClaim(Organization $organization, string $domain = 'app.acme.com'): OrganizationDomain
{
    return OrganizationDomain::factory()->host()->verified()->create(['organization_id' => $organization->id, 'domain' => $domain]);
}

it('resolves a verified custom host for a member', function (): void {
    hostClaim($this->organization);

    expect(new DomainOrganizationResolver()->resolve(hostRequest($this->member, 'http://APP.acme.com:8000/'))?->id)
        ->toBe($this->organization->id);
});

it('delegates an apex host to the session and a subdomain to the slug', function (): void {
    $resolver = new DomainOrganizationResolver();

    expect($resolver->resolve(hostRequest($this->member, 'http://starter.test/'))?->id)->toBe($this->organization->id)
        ->and($resolver->resolve(hostRequest($this->member, 'http://acme.starter.test/'))?->id)->toBe($this->organization->id)
        ->and($resolver->resolve(hostRequest(User::factory()->create(), 'http://acme.starter.test/')))->toBeNull();
});

it('resolves nothing for an IP literal or a nested label', function (string $url): void {
    expect(new DomainOrganizationResolver()->resolve(hostRequest($this->member, $url)))->toBeNull();
})->with(['ip' => 'http://127.0.0.1/', 'nested' => 'http://a.b.starter.test/']);

it('fails closed for an unverified, wrong-purpose or unknown host', function (): void {
    OrganizationDomain::factory()->host()->create(['organization_id' => $this->organization->id, 'domain' => 'pending.acme.com']);
    OrganizationDomain::factory()->verified()->create(['organization_id' => $this->organization->id, 'domain' => 'mail.acme.com']);
    $resolver = new DomainOrganizationResolver();

    expect($resolver->resolve(hostRequest($this->member, 'http://pending.acme.com/')))->toBeNull()
        ->and($resolver->resolve(hostRequest($this->member, 'http://mail.acme.com/')))->toBeNull()
        ->and($resolver->resolve(hostRequest($this->member, 'http://nobody.example.com/')))->toBeNull();
});

it('never hands a non-member or a guest the organization behind the host', function (): void {
    hostClaim($this->organization);
    $other = Organization::factory()->create();
    $outsider = User::factory()->forOrganization($other)->create();
    $resolver = new DomainOrganizationResolver();

    expect($resolver->resolve(hostRequest($outsider, 'http://app.acme.com/')))->toBeNull()
        ->and($resolver->resolve(hostRequest(null, 'http://app.acme.com/')))->toBeNull();
});

it('resolves nothing when the claimed organization is gone from the cache but not the row', function (): void {
    Cache::put('org-host:'.hash('sha256', 'app.acme.com'), (string) fake()->uuid(), 60);

    expect(new DomainOrganizationResolver()->resolve(hostRequest($this->member, 'http://app.acme.com/')))->toBeNull();
});

it('caches a hit for the host and forgets it on demand', function (): void {
    $claim = hostClaim($this->organization);
    $resolver = new DomainOrganizationResolver();
    $resolver->resolve(hostRequest($this->member, 'http://app.acme.com/'));

    expect(Cache::get('org-host:'.hash('sha256', 'app.acme.com')))->toBe($this->organization->id);

    $claim->forceFill(['verified_at' => null])->save();

    expect($resolver->resolve(hostRequest($this->member, 'http://app.acme.com/')))->not->toBeNull();

    DomainOrganizationResolver::forget('App.Acme.com.');

    expect($resolver->resolve(hostRequest($this->member, 'http://app.acme.com/')))->toBeNull();
});

it('does not cache a miss, so a host verified a moment later resolves at once', function (): void {
    $resolver = new DomainOrganizationResolver();

    expect($resolver->resolve(hostRequest($this->member, 'http://app.acme.com/')))->toBeNull();

    hostClaim($this->organization);

    expect($resolver->resolve(hostRequest($this->member, 'http://app.acme.com/')))->not->toBeNull();
});

it('forgets the cached host when a claim is removed or loses verification', function (): void {
    $claim = hostClaim($this->organization);
    DomainOrganizationResolver::verifiedOrganizationId('app.acme.com');

    resolve(RemoveOrganizationDomain::class)->handle($claim);

    expect(Cache::has('org-host:'.hash('sha256', 'app.acme.com')))->toBeFalse();

    hostClaim($this->organization, 'shop.acme.com')->forceFill(['failed_checks' => 2])->save();
    DomainOrganizationResolver::verifiedOrganizationId('shop.acme.com');
    fakeTxtRecords();

    $this->artisan('domains:recheck')->assertSuccessful();

    expect(Cache::has('org-host:'.hash('sha256', 'shop.acme.com')))->toBeFalse();
});

it('redirects every path on a custom host to the same path on the main host', function (): void {
    $this->get('http://shop.acme.com/login?x=1')->assertRedirect('http://starter.test/login?x=1');
    $this->get('http://shop.acme.com/dashboard')->assertRedirect('http://starter.test/dashboard');
});

it('leaves apex and subdomain hosts alone, and does nothing outside domain mode', function (): void {
    $this->get('http://starter.test/csrf-token')->assertNoContent();

    config()->set('organizations.resolver', 'session');

    $this->get('http://shop.acme.com/csrf-token')->assertNoContent();
});

it('answers the TLS check with 200 for a verified host and 404 for anything else', function (): void {
    hostClaim($this->organization);
    OrganizationDomain::factory()->host()->create(['organization_id' => $this->organization->id, 'domain' => 'pending.acme.com']);

    $this->get('http://shop.acme.com/.well-known/starter-domain-check?domain=App.Acme.com')->assertNoContent(200);
    $this->get('http://shop.acme.com/.well-known/starter-domain-check?domain=pending.acme.com')->assertNoContent(404);
    $this->get('http://shop.acme.com/.well-known/starter-domain-check?domain=nobody.example.com')->assertNoContent(404);
    $this->get('http://shop.acme.com/.well-known/starter-domain-check?domain=not a host')->assertNoContent(404);
    $this->get('http://shop.acme.com/.well-known/starter-domain-check')->assertNoContent(404);
});

it('rate limits the TLS check', function (): void {
    foreach (range(1, 60) as $ignored) {
        $this->get('/.well-known/starter-domain-check?domain=x.example.com');
    }

    $this->getJson('/.well-known/starter-domain-check?domain=x.example.com')->assertTooManyRequests();
});
