<?php

declare(strict_types=1);

use App\Models\Organization;
use App\Models\User;
use Inertia\Testing\AssertableInertia;

beforeEach(function (): void {
    $this->organization = Organization::factory()->create();
    $this->member = User::factory()->forOrganization($this->organization)->create();
});

it('Help serves a docs page as JSON to a signed-in member', function (): void {
    $this->actingAs($this->member)
        ->getJson(route('help.show', ['section' => 'features', 'page' => 'interface']))
        ->assertOk()
        ->assertJsonPath('section', 'features')
        ->assertJsonPath('slug', 'interface')
        ->assertJsonPath('title', 'Interface')
        ->assertJsonStructure(['description', 'html', 'sourceUrl']);
});

it('Help sends a guest to sign in', function (): void {
    $this->getJson(route('help.show', ['section' => 'features', 'page' => 'interface']))
        ->assertUnauthorized();
});

it('Help answers 404 for an unknown, superseded or hostile page', function (string $section, string $page): void {
    $this->actingAs($this->member)
        ->getJson(route('help.show', ['section' => $section, 'page' => $page]))
        ->assertNotFound();
})->with([
    'unknown page' => ['features', 'nope'],
    'unknown section' => ['nope', 'interface'],
    'audit folder' => ['_meta', 'lint'],
]);

it('Help rejects a path built from input', function (): void {
    $this->actingAs($this->member)->getJson('/help/features/..%2F..%2FSETUP')->assertNotFound();
});

it('Help topic is shared for a mapped screen and null for an unmapped one', function (): void {
    $this->actingAs($this->member)->get(route('dashboard'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('helpTopic.section', 'features')
            ->where('helpTopic.page', 'interface'));

    config()->set('site.help_topics', []);

    $this->actingAs($this->member)->get(route('dashboard'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('helpTopic', null));
});

it('Help topic is not shared with a guest', function (): void {
    $this->get(route('docs.index'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('helpTopic', null));
});
