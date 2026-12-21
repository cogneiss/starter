<?php

declare(strict_types=1);

use App\Auth\Resolvers\SubdomainOrganizationResolver;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Http\Request;

beforeEach(function (): void {
    config()->set('app.url', 'http://starter.test');
    config()->set('organizations.apex_hosts', ['www.starter.test']);
});

function subdomainRequest(?User $user, string $url): Request
{
    $request = Request::create($url);
    $request->setUserResolver(fn (): ?User => $user);

    return $request;
}

it('resolves the organization named by the subdomain for a member', function (): void {
    $organization = Organization::factory()->create(['slug' => 'acme']);
    $user = User::factory()->forOrganization($organization)->create();

    expect(new SubdomainOrganizationResolver()->resolve(subdomainRequest($user, 'http://ACME.starter.test:8000/'))?->id)
        ->toBe($organization->id);
});

it('resolves nothing on an apex host, even one that matches a slug', function (): void {
    $organization = Organization::factory()->create(['slug' => 'www']);
    $user = User::factory()->forOrganization($organization)->create();

    expect(new SubdomainOrganizationResolver()->resolve(subdomainRequest($user, 'http://www.starter.test/')))->toBeNull()
        ->and(new SubdomainOrganizationResolver()->resolve(subdomainRequest($user, 'http://starter.test/')))->toBeNull();
});

it('resolves nothing for a nested label, a custom domain or an IP literal', function (string $url): void {
    $organization = Organization::factory()->create(['slug' => 'acme']);
    $user = User::factory()->forOrganization($organization)->create();

    expect(new SubdomainOrganizationResolver()->resolve(subdomainRequest($user, $url)))->toBeNull();
})->with([
    'nested' => 'http://acme.team.starter.test/',
    'custom domain' => 'http://acme.customer.com/',
    'ip' => 'http://127.0.0.1/',
]);

it('resolves nothing for a reserved label even when a row holds that slug', function (): void {
    $organization = Organization::factory()->create(['slug' => 'admin']);
    $user = User::factory()->forOrganization($organization)->create();

    expect(new SubdomainOrganizationResolver()->resolve(subdomainRequest($user, 'http://admin.starter.test/')))->toBeNull();
});

it('resolves nothing for an unknown slug, a guest or a non-member', function (): void {
    $organization = Organization::factory()->create(['slug' => 'acme']);
    $resolver = new SubdomainOrganizationResolver();

    expect($resolver->resolve(subdomainRequest(User::factory()->forOrganization($organization)->create(), 'http://other.starter.test/')))->toBeNull()
        ->and($resolver->resolve(subdomainRequest(null, 'http://acme.starter.test/')))->toBeNull()
        ->and($resolver->resolve(subdomainRequest(User::factory()->create(), 'http://acme.starter.test/')))->toBeNull();
});
