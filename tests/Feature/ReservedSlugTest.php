<?php

declare(strict_types=1);

use App\Actions\CreateOrganization;
use App\Auth\Resolvers\SubdomainOrganizationResolver;
use App\Models\Organization;
use App\Models\User;
use App\Support\ReservedSlugs;
use Illuminate\Http\Request;

it('refuses to rename an organization to a reserved slug', function (string $slug): void {
    $organization = Organization::factory()->create();
    $user = User::factory()->forOrganization($organization)->create();

    $this->actingAs($user)
        ->fromRoute('organization.edit')
        ->patch(route('organization.update'), ['name' => 'Acme', 'slug' => $slug, 'require_two_factor' => false])
        ->assertSessionHasErrors(['slug' => __('ui.reserved_slug.message')]);

    expect($organization->refresh()->slug)->not->toBe($slug);
})->with(['admin', 'billing', 'dashboard']);

it('avoids a reserved slug when creating an organization', function (): void {
    $organization = resolve(CreateOrganization::class)->handle(User::factory()->create(), 'Admin');

    expect($organization->slug)->toStartWith('admin-')->not->toBe('admin');
});

it('uses the plain slug when it is not reserved', function (): void {
    $organization = resolve(CreateOrganization::class)->handle(User::factory()->create(), 'Acme Corp');

    expect($organization->slug)->toBe('acme-corp');
});

it('never resolves a reserved subdomain, even for an existing row', function (): void {
    config()->set('app.url', 'http://starter.test');

    $organization = Organization::factory()->create(['slug' => 'admin']);
    $user = User::factory()->forOrganization($organization)->create();

    $request = Request::create('http://admin.starter.test/');
    $request->setUserResolver(fn (): User => $user);

    expect(resolve(SubdomainOrganizationResolver::class)->resolve($request))->toBeNull();
});

it('falls back to a generic slug when the name has no usable characters', function (): void {
    $organization = resolve(CreateOrganization::class)->handle(User::factory()->create(), '!!!');

    expect($organization->slug)->toStartWith('organization')
        ->and(resolve(ReservedSlugs::class)->has($organization->slug))->toBeFalse();
});
