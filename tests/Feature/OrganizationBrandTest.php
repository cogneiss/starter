<?php

declare(strict_types=1);

use App\Http\Requests\UpdateOrganizationRequest;
use App\Models\Organization;
use App\Models\User;
use App\Onboarding\Steps\BrandOrganizationStep;
use App\Support\BrandPalette;
use App\Support\OrganizationContext;
use Illuminate\Support\Facades\Validator;
use Inertia\Inertia;

/**
 * @return array{0: User, 1: Organization}
 */
function brandAdmin(array $attributes = []): array
{
    $organization = Organization::factory()->create($attributes);

    return [User::factory()->forOrganization($organization)->create(), $organization];
}

/**
 * @param  array<string, mixed>  $brand
 * @return array<string, mixed>
 */
function brandPayload(Organization $organization, array $brand = []): array
{
    return [
        'name' => $organization->name,
        'slug' => $organization->slug,
        'require_two_factor' => false,
        ...$brand,
    ];
}

it('saves both brand colours', function (): void {
    [$user, $organization] = brandAdmin();

    $this->actingAs($user)
        ->fromRoute('organization.edit')
        ->patch(route('organization.update'), brandPayload($organization, [
            'brand_primary_color' => '#7C3AED',
            'brand_accent_color' => '#059669',
        ]))
        ->assertRedirectToRoute('organization.edit');

    expect($organization->refresh()->brand_primary_color)->toBe('#7C3AED')
        ->and($organization->brand_accent_color)->toBe('#059669');
});

it('clears a colour with null', function (): void {
    [$user, $organization] = brandAdmin(['brand_primary_color' => '#7C3AED']);

    $this->actingAs($user)
        ->patch(route('organization.update'), brandPayload($organization, ['brand_primary_color' => null]))
        ->assertRedirect();

    expect($organization->refresh()->brand_primary_color)->toBeNull();
});

it('leaves stored colours alone when the fields are omitted', function (): void {
    [$user, $organization] = brandAdmin(['brand_primary_color' => '#7C3AED', 'brand_accent_color' => '#059669']);

    $this->actingAs($user)
        ->patch(route('organization.update'), brandPayload($organization))
        ->assertRedirect();

    expect($organization->refresh()->brand_primary_color)->toBe('#7C3AED')
        ->and($organization->brand_accent_color)->toBe('#059669');
});

it('refuses a value that is not six hex digits', function (string $value): void {
    [$user, $organization] = brandAdmin();

    $this->actingAs($user)
        ->fromRoute('organization.edit')
        ->patch(route('organization.update'), brandPayload($organization, ['brand_primary_color' => $value]))
        ->assertSessionHasErrors(['brand_primary_color' => __('ui.brand.invalid')]);

    expect($organization->refresh()->brand_primary_color)->toBeNull();
})->with(['#fff', 'red', '#12345g', '#12345678']);

it('refuses a trailing newline when the rule runs without the trim middleware', function (): void {
    [, $organization] = brandAdmin();

    resolve(OrganizationContext::class)->runAs($organization, function (): void {
        $rules = new UpdateOrganizationRequest()->rules();

        expect(Validator::make(['brand_primary_color' => "#123456\n"], ['brand_primary_color' => $rules['brand_primary_color']])->fails())->toBeTrue();
    });
});

it('refuses a bad hex on a precognitive request', function (): void {
    [$user] = brandAdmin();

    $this->actingAs($user)
        ->withHeaders(['Precognition' => 'true', 'Precognition-Validate-Only' => 'brand_accent_color'])
        ->patchJson(route('organization.update'), ['brand_accent_color' => 'nope'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('brand_accent_color');
});

it('refuses a member without the update permission', function (): void {
    $organization = Organization::factory()->create();
    $user = User::factory()->forOrganization($organization, 'Member')->create();

    $this->actingAs($user)
        ->patch(route('organization.update'), brandPayload($organization, ['brand_primary_color' => '#7C3AED']))
        ->assertForbidden();

    expect($organization->refresh()->brand_primary_color)->toBeNull();
});

it('asks the browser for a full page load when a colour changed', function (): void {
    [$user, $organization] = brandAdmin();

    $this->actingAs($user)
        ->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => (string) Inertia::getVersion()])
        ->patch(route('organization.update'), brandPayload($organization, ['brand_primary_color' => '#7C3AED']))
        ->assertStatus(409)
        ->assertHeader('X-Inertia-Location', route('organization.edit'));
});

it('redirects as usual on an Inertia request that changes no colour', function (): void {
    [$user, $organization] = brandAdmin();

    $this->actingAs($user)
        ->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => (string) Inertia::getVersion()])
        ->patch(route('organization.update'), brandPayload($organization, ['name' => 'Renamed Inc.']))
        ->assertRedirectToRoute('organization.edit');
});

it('hands the edit page the saved colours and the defaults', function (): void {
    [$user] = brandAdmin(['brand_primary_color' => '#7C3AED']);

    $this->actingAs($user)
        ->get(route('organization.edit'))
        ->assertInertia(fn ($page) => $page
            ->where('brand.primary', '#7C3AED')
            ->where('brand.accent', null)
            ->where('brand.defaultPrimary', BrandPalette::DEFAULT_PRIMARY)
            ->where('brand.defaultAccent', BrandPalette::DEFAULT_ACCENT));
});

it('prints no aliases for an organization without saved colours', function (): void {
    [$user] = brandAdmin();

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertDontSee('html:root', false)
        ->assertDontSee('--primary:', false);
});

it('aliases the primary tokens only for a saved primary colour', function (): void {
    [$user] = brandAdmin(['brand_primary_color' => '#7C3AED']);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertSee('html:root', false)
        ->assertSee('--primary: var(--brand-primary);', false)
        ->assertSee('--primary-foreground: var(--brand-on-primary);', false)
        ->assertSee('--ring: var(--brand-primary);', false)
        ->assertSee('--chart-1: var(--brand-primary);', false)
        ->assertDontSee('--chart-3:', false);
});

it('aliases the chart accent only for a saved accent colour', function (): void {
    [$user] = brandAdmin(['brand_accent_color' => '#059669']);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertSee('--chart-3: var(--brand-accent);', false)
        ->assertDontSee('--primary: var(--brand-primary);', false);
});

it('completes the brand onboarding step once a colour is saved', function (): void {
    [$user, $organization] = brandAdmin();
    $step = new BrandOrganizationStep();

    expect($step->isComplete($user, $organization))->toBeFalse();

    $this->actingAs($user)
        ->patch(route('organization.update'), brandPayload($organization, ['brand_primary_color' => '#7C3AED']));

    expect($step->isComplete($user, $organization->refresh()))->toBeTrue();
});
