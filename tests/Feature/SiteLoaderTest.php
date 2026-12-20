<?php

declare(strict_types=1);

use App\Actions\LoadDocPages;
use App\Actions\LoadFeatureSections;
use Illuminate\Support\Facades\File;

function loaderFixture(array $files): string
{
    $folder = storage_path('framework/testing/loader-'.uniqid());

    foreach ($files as $path => $contents) {
        File::ensureDirectoryExists(dirname($folder.'/'.$path));
        File::put($folder.'/'.$path, $contents);
    }

    return $folder;
}

afterEach(function (): void {
    foreach (File::glob(storage_path('framework/testing/loader-*')) as $folder) {
        File::deleteDirectory($folder);
    }
});

it('Feature loader throws on a duplicate slug', function (): void {
    $folder = loaderFixture(['FEATURES.md' => "## One\n\n### Same\n\nA\n\n### Same\n\nB\n"]);
    config()->set('site.features_path', $folder.'/FEATURES.md');

    resolve(LoadFeatureSections::class)->handle();
})->throws(LogicException::class, 'Duplicate feature slug [same]');

it('Feature loader reads sections, summaries and fences', function (): void {
    $folder = loaderFixture(['FEATURES.md' => <<<'MD'
# Features

## Group

Intro that belongs to no page.

### Table first

| Feature | Details |
| --- | --- |
| Alpha | **Bold** `code` [link](x.md) |

### List first

- **Item** — with [a link](x.md) and a long tail that goes on and on and on and on and on and on and on and on and on and on and on and on and on and on and on and on and on and on and on and on and on and on and on and on and on and on and on and on and on and on and on and on  and on and on and on and on and on and on and on and on and on and on and on and on and on and on and on and on and on.

### Prose

```bash
### not a heading
```

## Solo

Own page.

## Empty

MD]);
    config()->set('site.features_path', $folder.'/FEATURES.md');

    $sections = resolve(LoadFeatureSections::class)->handle()->keyBy('slug');

    expect($sections->keys()->all())->toBe(['table-first', 'list-first', 'prose', 'solo', 'empty'])
        ->and($sections['table-first']->summary)->toBe('Alpha: Bold code link')
        ->and($sections['table-first']->group)->toBe('Group')
        ->and($sections['list-first']->summary)->toEndWith('...')
        ->and(mb_strlen($sections['list-first']->summary))->toBeLessThanOrEqual(183)
        ->and($sections['prose']->body)->toContain('### not a heading')
        ->and($sections['solo']->group)->toBe('Solo')
        ->and($sections['empty']->summary)->toBe('');
});

it('Feature loader returns nothing when FEATURES.md is missing', function (): void {
    config()->set('site.features_path', storage_path('framework/testing/none.md'));

    expect(resolve(LoadFeatureSections::class)->handle())->toBeEmpty();
});

it('Doc loader throws on a duplicate section and page', function (): void {
    $folder = loaderFixture([
        'wiki/getting-started/setup.md' => "# Clash\n",
        'SETUP.md' => "# Setup\n",
    ]);
    config()->set('site.docs_path', $folder.'/wiki');
    config()->set('site.setup_path', $folder.'/SETUP.md');

    resolve(LoadDocPages::class)->handle();
})->throws(LogicException::class, 'Duplicate docs page [getting-started/setup]');

it('Doc loader titles, describes and orders pages', function (): void {
    $folder = loaderFixture([
        'wiki/domains/zeta.md' => "---\ntitle: Zeta\ndescription: Given.\n---\n\nBody\n",
        'wiki/domains/alpha.md' => "# Alpha heading\n\n| a | b |\n\nSee [[x/y|the label]], [[x/z]] and [link](q.md) with `code` and **bold**.\n",
        'wiki/domains/old.md' => "---\ntitle: Old\nstatus: superseded\n---\n\nGone\n",
        'wiki/odd/no-title.md' => 'Just words, no heading and a very long line '.str_repeat('word ', 60)."\n",
        'wiki/_meta/lint.md' => "# Hidden\n",
        'wiki/architecture/first.md' => "# First\n\n- list only\n",
    ]);
    config()->set('site.docs_path', $folder.'/wiki');
    config()->set('site.setup_path', $folder.'/missing.md');

    $pages = resolve(LoadDocPages::class)->handle();

    expect($pages->map(fn ($page): string => $page->section.'/'.$page->slug)->all())
        ->toBe(['architecture/first', 'domains/alpha', 'domains/zeta', 'odd/no-title'])
        ->and($pages[1]->title)->toBe('Alpha heading')
        ->and($pages[1]->description)->toBe('See the label, x/z and link with code and bold.')
        ->and($pages[2]->description)->toBe('Given.')
        ->and($pages[3]->title)->toBe('No Title')
        ->and(mb_strlen($pages[3]->description))->toBeLessThanOrEqual(203)
        ->and($pages[0]->description)->toBe('');
});

it('Doc loader carries the Known limit comment about caching', function (): void {
    expect(file_get_contents(app_path('Actions/LoadDocPages.php')))->toContain('Known limit:');
});

it('Loaders skip a slug that is not url-safe', function (): void {
    $folder = loaderFixture([
        'wiki/a/Bad Name.md' => "# Bad\n",
        'wiki/a/good.md' => "# Good\n",
        'FEATURES.md' => "## !!!\n\nSkipped.\n\n## Fine\n\nKept.\n",
    ]);
    config()->set('site.docs_path', $folder.'/wiki');
    config()->set('site.setup_path', $folder.'/none.md');
    config()->set('site.features_path', $folder.'/FEATURES.md');

    expect(resolve(LoadDocPages::class)->handle()->pluck('slug')->all())->toBe(['good'])
        ->and(resolve(LoadFeatureSections::class)->handle()->pluck('slug')->all())->toBe(['fine']);
});
