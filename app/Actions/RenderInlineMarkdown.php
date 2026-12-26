<?php

declare(strict_types=1);

namespace App\Actions;

use Illuminate\Support\Str;

/**
 * Turns an author's inline Markdown into a small, safe HTML fragment: strong,
 * em, code and links only. Raw HTML and unsafe links are stripped by the
 * renderer, the text is squished onto one line so no block syntax can form,
 * and a tag allowlist plus a link-scheme filter run over the result. The two
 * regular expressions read the renderer's output, never the author's input:
 * `href` is always the first attribute and every quote inside a value or text
 * is `&quot;`.
 */
final readonly class RenderInlineMarkdown
{
    public function handle(string $markdown): string
    {
        $html = strip_tags(Str::inlineMarkdown(Str::squish($markdown), [
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
        ]), ['a', 'code', 'em', 'strong']);

        $html = (string) preg_replace('~<a href="(?!https?://|mailto:|/(?![/\\\\]))[^"]*"~i', '<a', $html);

        return mb_trim((string) preg_replace('~<a href="https?://[^"]*"~i', '$0 target="_blank" rel="noopener noreferrer"', $html));
    }
}
