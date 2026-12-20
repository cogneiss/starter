<?php

declare(strict_types=1);

namespace App\Actions;

use App\Support\Site\DocPage;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;

final readonly class RewriteDocLinks
{
    /**
     * Turn the links a repository file uses into links the site can serve:
     * wikilinks and relative `.md` links to a docs page, FEATURES.md to the
     * features index, the wiki index to the docs index, any other tracked file to the repository on GitHub.
     * A target that does not resolve is left as plain text. Fenced code and
     * code spans are never touched.
     *
     * @param  Collection<int, DocPage>  $pages
     */
    public function handle(string $markdown, string $sourcePath, Collection $pages): string
    {
        $code = [];

        $masked = preg_replace_callback('/^[ \t]*(?:```|~~~).*?^[ \t]*(?:```|~~~)[^\n]*$|`[^`\n]*`/ms', function (array $found) use (&$code): string {
            $code[] = $found[0];

            return "\0".(count($code) - 1)."\0";
        }, $markdown) ?? $markdown;

        return preg_replace_callback("/\0(\d+)\0/", fn (array $found): string => $code[(int) $found[1]], $this->rewrite($masked, $sourcePath, $pages)) ?? $markdown;
    }

    /**
     * @param  Collection<int, DocPage>  $pages
     */
    private function rewrite(string $text, string $sourcePath, Collection $pages): string
    {
        $text = preg_replace_callback('/\[\[([^\]|]+)(?:\|([^\]]+))?\]\]/', function (array $found) use ($pages): string {
            $target = mb_trim($found[1]);
            $page = $pages->first(fn (DocPage $page): bool => $page->section.'/'.$page->slug === $target);

            if (! $page instanceof DocPage) {
                return mb_trim($found[2] ?? $target);
            }

            return '['.mb_trim($found[2] ?? $page->title).']('.$this->docUrl($page).')';
        }, $text) ?? $text;

        return preg_replace_callback('/(?<!!)\[([^\]]*)\]\(([^)\s]+)(\s+"[^"]*")?\)/', function (array $found) use ($sourcePath, $pages): string {
            $url = $this->resolve($found[2], $sourcePath, $pages);

            return $url === null ? $found[1] : '['.$found[1].']('.$url.($found[3] ?? '').')';
        }, $text) ?? $text;
    }

    /**
     * The link to use, the same link when it is not a repository path, or null
     * when it points at nothing.
     *
     * @param  Collection<int, DocPage>  $pages
     */
    private function resolve(string $href, string $sourcePath, Collection $pages): ?string
    {
        if (preg_match('#^([a-z][a-z0-9+.-]*:|/|\#|\?)#i', $href) === 1) {
            return $href;
        }

        [$path, $suffix] = [Str::before($href, '#'), str_contains($href, '#') ? '#'.Str::after($href, '#') : ''];

        $root = realpath(base_path());
        $resolved = realpath(dirname(base_path($sourcePath)).'/'.rawurldecode(Str::before($path, '?')));

        if ($root === false || $resolved === false || ! str_starts_with($resolved, $root.DIRECTORY_SEPARATOR)) {
            return null;
        }

        $relative = mb_substr($resolved, mb_strlen($root) + 1);

        if ($resolved === realpath(config()->string('site.features_path'))) {
            return route('features.index', absolute: false);
        }

        if ($resolved === realpath(config()->string('site.docs_path').'/index.md')) {
            return route('docs.index', absolute: false);
        }

        $page = $pages->first(fn (DocPage $page): bool => $page->path === $relative);

        if ($page instanceof DocPage) {
            return $this->docUrl($page).$suffix;
        }

        if (! Process::path(base_path())->run(['git', 'ls-files', '--error-unmatch', '--', $relative])->successful()) {
            return null;
        }

        return config()->string('site.repository_url').'/blob/main/'.$relative.$suffix;
    }

    private function docUrl(DocPage $page): string
    {
        return route('docs.show', ['section' => $page->section, 'page' => $page->slug], absolute: false);
    }
}
