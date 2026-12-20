<?php

declare(strict_types=1);

use App\Actions\LoadDocPages;
use App\Actions\LoadFeatureSections;
use Illuminate\Support\Facades\File;

/**
 * A scratch wiki, a features file and a setup file inside the repository, so
 * relative links can resolve against real paths.
 */
function docsFixture(array $pages, string $features = "## Group\n\nBody.\n"): string
{
    $folder = storage_path('framework/testing/docs-'.uniqid());

    foreach ($pages as $path => $contents) {
        File::ensureDirectoryExists(dirname($folder.'/wiki/'.$path));
        File::put($folder.'/wiki/'.$path, $contents);
    }

    File::put($folder.'/FEATURES.md', $features);
    File::put($folder.'/SETUP.md', "# Setup\n\nHello.\n");

    config()->set('site.docs_path', $folder.'/wiki');
    config()->set('site.features_path', $folder.'/FEATURES.md');
    config()->set('site.setup_path', $folder.'/SETUP.md');

    return $folder;
}

afterEach(function (): void {
    foreach (File::glob(storage_path('framework/testing/docs-*')) as $folder) {
        File::deleteDirectory($folder);
    }
});

function docsHtml(string $section, string $page): string
{
    return test()->get(route('docs.show', ['section' => $section, 'page' => $page]))->inertiaProps('page.html');
}

it('Docs rewrites wikilinks to docs routes and leaves dead ones as text', function (): void {
    docsFixture([
        's/p.md' => "# Target\n\nBody.\n",
        'a/b.md' => "---\ntitle: Source\n---\n\nSee [[s/p|Label]], [[s/p]], [[x/y]] and [[x/z|Gone]].\n",
    ]);

    $html = docsHtml('a', 'b');

    expect($html)->toContain('<a href="/docs/s/p">Label</a>')
        ->toContain('<a href="/docs/s/p">Target</a>')
        ->toContain('x/y')
        ->toContain('Gone')
        ->not->toContain('<a href="x')
        ->not->toContain('[[');
});

it('Docs escapes raw html and drops unsafe links', function (): void {
    docsFixture(['a/b.md' => "# T\n\n<script>alert(1)</script>\n\n[x](javascript:alert(1))\n"]);

    expect(docsHtml('a', 'b'))->not->toContain('<script')->not->toContain('href="javascript:');
});

it('Docs rewrites relative links by what they point at', function (): void {
    $folder = docsFixture([
        'a/b.md' => "# Source\n\n[page](c.md#part) [setup](../../SETUP.md) [features](../../FEATURES.md) [file](../../config/site.php) [missing](nope.md) [out](../../../../../../../../../../../../etc/hosts) [ext](https://example.com/x.md) [top](/pricing) [wiki](../index.md) [anchor](#here) ![img](pic.png)\n\n`[[a/c]]` and [t](c.md \"Title\")\n\n```\n[[a/c]] [x](c.md)\n```\n",
        'a/c.md' => "# Other\n",
        'index.md' => "# Index\n",
    ]);

    $html = docsHtml('a', 'b');

    expect($html)->toContain('href="/docs/a/c#part"')
        ->toContain('href="/docs/getting-started/setup"')
        ->toContain('href="/features"')
        ->toContain('href="https://example.com/x.md"')
        ->toContain('href="/pricing"')
        ->toContain('href="/docs"')
        ->toContain('href="#here"')
        ->toContain('<code>[[a/c]]</code>')
        ->toContain('[x](c.md)')
        ->toContain('title="Title"')
        ->not->toContain('nope.md"')
        ->not->toContain('etc/hosts"')
        ->toContain('out');

    expect($folder)->toBeDirectory();
});

it('Docs links an existing repository file to GitHub', function (): void {
    docsFixture(['a/b.md' => "# Source\n\n[cfg](../../../../../../config/site.php)\n"]);

    expect(docsHtml('a', 'b'))->toContain('href="'.config('site.repository_url').'/blob/main/config/site.php"');
});

it('Docs links a tracked file only and leaves an ignored one as text', function (): void {
    docsFixture(['a/b.md' => "# Source\n\n[ignored](../../../../../../vendor/autoload.php) [kept](../../../../../../config/site.php)\n"]);

    $html = docsHtml('a', 'b');

    expect($html)->toContain('/blob/main/config/site.php')
        ->not->toContain('vendor/autoload.php')
        ->toContain('ignored');
});

it('Docs leaves an indented fenced block verbatim', function (): void {
    docsFixture(['a/b.md' => "# Source\n\n1. Step\n\n   ```bash\n   [e](../FEATURES.md)\n   ```\n"]);

    expect(docsHtml('a', 'b'))->toContain('[e](../FEATURES.md)')->not->toContain('href="/features"');
});

it('The real wiki and FEATURES.md load without a duplicate', function (): void {
    expect(resolve(LoadDocPages::class)->handle())->not->toBeEmpty()
        ->and(resolve(LoadFeatureSections::class)->handle())->not->toBeEmpty();
});
