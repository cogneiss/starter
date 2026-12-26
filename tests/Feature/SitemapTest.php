<?php

declare(strict_types=1);

it('Sitemap lists the public pages and the posts as valid xml', function (): void {
    $response = $this->get(route('sitemap'))->assertOk();

    expect($response->headers->get('Content-Type'))->toContain('application/xml');

    $xml = simplexml_load_string((string) $response->getContent());

    expect($xml)->not->toBeFalse();

    preg_match_all('#<loc>(.*?)</loc>#', (string) $response->getContent(), $matches);

    $locations = $matches[1];

    expect($locations)->toContain(route('home'), route('blog.index'), route('changelog'), route('blog.show', 'hello-world'))
        ->and((string) $xml->url[1]->lastmod)->toBe('2026-10-31');
});

it('Sitemap lists every features and docs page once and none that are hidden', function (): void {
    $content = (string) $this->get(route('sitemap'))->getContent();

    preg_match_all('#<loc>(.*?)</loc>#', $content, $matches);

    $locations = $matches[1];

    expect($locations)->toHaveCount(count(array_unique($locations)))
        ->toContain(route('features.index'), route('features.show', 'authentication'), route('docs.index'), route('docs.show', ['section' => 'getting-started', 'page' => 'setup']))
        ->and($content)->not->toContain('auth-drivers')->not->toContain('_meta')
        ->and(collect($locations)->filter(fn (string $loc): bool => str_starts_with($loc, route('features.index').'/')))->toHaveCount(25)
        ->and(collect($locations)->filter(fn (string $loc): bool => str_starts_with($loc, route('docs.index').'/')))->toHaveCount(106);
});

it('Sitemap lists the pricing page last while billing is on', function (): void {
    config()->set('billing.enabled', true);

    preg_match_all('#<loc>(.*?)</loc>#', (string) $this->get(route('sitemap'))->getContent(), $matches);

    expect(end($matches[1]))->toBe(route('pricing'));
});

it('Sitemap leaves out sign-in, app and admin routes', function (): void {
    $content = (string) $this->get(route('sitemap'))->getContent();

    expect($content)->not->toContain('/dashboard')
        ->not->toContain('/settings')
        ->not->toContain('/admin')
        ->not->toContain('/login');
});

it('Sitemap omits lastmod on the blog index when there are no posts', function (): void {
    config()->set('site.blog_path', storage_path('framework/testing/none'));

    $xml = simplexml_load_string((string) $this->get(route('sitemap'))->getContent());

    expect((string) $xml->url[0]->loc)->toBe(route('home'))
        ->and(isset($xml->url[1]->lastmod))->toBeFalse();
});

it('Sitemap is what robots.txt points to', function (): void {
    $this->get('/robots.txt')
        ->assertOk()
        ->assertSee('Sitemap: '.route('sitemap'));
});
