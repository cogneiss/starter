<?php

declare(strict_types=1);

use App\Actions\LoadLegalPage;
use App\Enums\LegalDocument;
use Illuminate\Support\Facades\File;

it('renders each legal page publicly with its version', function (LegalDocument $document): void {
    $page = resolve(LoadLegalPage::class)->handle($document);

    $this->get(route('legal.show', $document))
        ->assertOk()
        ->assertInertia(fn ($inertia) => $inertia
            ->component('legal/show')
            ->where('page.title', $page->title)
            ->where('page.version', $page->version)
            ->has('page.html'));
})->with([LegalDocument::Terms, LegalDocument::Privacy]);

it('answers 404 for any other document', function (): void {
    $this->get('/legal/other')->assertNotFound();
});

it('escapes raw html in a legal file', function (): void {
    $directory = sys_get_temp_dir().'/legal-'.uniqid();
    File::ensureDirectoryExists($directory);
    File::put("{$directory}/terms.md", "---\ntitle: Terms\nversion: \"1\"\n---\n\n<script>alert(1)</script>\n");
    config()->set('site.legal_path', $directory);

    $this->get(route('legal.show', LegalDocument::Terms))
        ->assertInertia(fn ($inertia) => $inertia->where('page.html', fn (string $html): bool => ! str_contains($html, '<script>')));

    File::deleteDirectory($directory);
});

it('parses both shipped files with a string version', function (LegalDocument $document): void {
    $page = resolve(LoadLegalPage::class)->handle($document);

    expect($page->version)->toBe('2026-12-26')
        ->and($page->title)->not->toBe('');
})->with([LegalDocument::Terms, LegalDocument::Privacy]);

it('throws for a missing, malformed or incomplete file', function (string $contents, ?string $message): void {
    $directory = sys_get_temp_dir().'/legal-'.uniqid();
    File::ensureDirectoryExists($directory);
    config()->set('site.legal_path', $directory);

    if ($contents !== '') {
        File::put("{$directory}/terms.md", $contents);
    }

    expect(fn () => resolve(LoadLegalPage::class)->handle(LegalDocument::Terms))
        ->toThrow(LogicException::class, (string) $message);

    File::deleteDirectory($directory);
})->with([
    'missing file' => ['', 'is missing'],
    'no front matter' => ["just text\n", 'no valid front matter'],
    'no title' => ["---\nversion: \"1\"\n---\nbody\n", 'no title'],
    'no version' => ["---\ntitle: Terms\n---\nbody\n", 'quoted string version'],
    'version wider than the column' => ["---\ntitle: Terms\nversion: \"".'1234567890123456789012345678901234'."\"\n---\nbody\n", 'longer than 32'],
    'unquoted date version' => ["---\ntitle: Terms\nversion: 2026-12-26\n---\nbody\n", 'quoted string version'],
]);

it('lists both pages in the sitemap', function (): void {
    $xml = $this->get('/sitemap.xml')->getContent();

    expect($xml)->toContain(route('legal.show', LegalDocument::Terms))
        ->and($xml)->toContain(route('legal.show', LegalDocument::Privacy));
});
