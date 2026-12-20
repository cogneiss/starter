<?php

declare(strict_types=1);

use App\Actions\LoadDocPages;
use App\Actions\ResolveHelpTopic;
use App\Support\Site\DocPage;

beforeEach(function (): void {
    config()->set('site.help_topics', [
        'organization' => ['section' => 'features', 'page' => 'organizations'],
        'organization-member' => ['section' => 'domains', 'page' => 'models'],
        'organization.settings' => ['section' => 'domains', 'page' => 'multi-tenancy'],
    ]);
});

it('Help topic resolves an exact route name', function (): void {
    $topic = resolve(ResolveHelpTopic::class)->handle('organization');

    expect($topic?->section)->toBe('features')->and($topic?->page)->toBe('organizations');
});

it('Help topic takes the longest name prefix on a dot boundary', function (): void {
    $action = resolve(ResolveHelpTopic::class);

    expect($action->handle('organization.settings.edit')?->page)->toBe('multi-tenancy')
        ->and($action->handle('organization.index')?->page)->toBe('organizations')
        ->and($action->handle('organization-member.edit')?->page)->toBe('models');
});

it('Help topic is null for a route nothing maps and for no route', function (): void {
    $action = resolve(ResolveHelpTopic::class);

    expect($action->handle('organizations.index'))->toBeNull()
        ->and($action->handle('billing.show'))->toBeNull()
        ->and($action->handle(null))->toBeNull();
});

it('Every configured help topic points at a page the docs serve', function (): void {
    $served = resolve(LoadDocPages::class)->handle()
        ->map(fn (DocPage $doc): string => $doc->section.'/'.$doc->slug)
        ->all();

    $missing = collect((require base_path('config/site.php'))['help_topics'])
        ->reject(fn (array $topic): bool => in_array($topic['section'].'/'.$topic['page'], $served, true))
        ->keys()
        ->all();

    expect($missing)->toBe([]);
});
