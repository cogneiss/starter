<?php

declare(strict_types=1);

use App\Actions\RenderInlineMarkdown;

it('Inline markdown renders to the exact safe html', function (string $input, string $expected): void {
    expect(resolve(RenderInlineMarkdown::class)->handle($input))->toBe($expected);
})->with([
    'emphasis and code' => ['**b** *i* `c <b>`', '<strong>b</strong> <em>i</em> <code>c &lt;b&gt;</code>'],
    'external link' => ['[l](https://e.com?a=1&b=2)', '<a href="https://e.com?a=1&amp;b=2" target="_blank" rel="noopener noreferrer">l</a>'],
    'in-app path' => ['[r](/settings)', '<a href="/settings">r</a>'],
    'bare email' => ['a@b.co', '<a href="mailto:a@b.co">a@b.co</a>'],
    'script tag' => ['<script>alert(1)</script>', 'alert(1)'],
    'tag with handler' => ['<b onclick=x>hi</b>', 'hi'],
    'javascript scheme' => ['[x](javascript:alert(1))', '<a>x</a>'],
    'mixed case scheme' => ['[x](JaVaScRiPt:alert(1))', '<a>x</a>'],
    'entity scheme' => ['[x](java&#115;cript:alert(1))', '<a>x</a>'],
    'data scheme' => ['[x](data:text/html,x)', '<a>x</a>'],
    'ms-msdt scheme' => ['[x](ms-msdt:x)', '<a>x</a>'],
    'tel scheme' => ['[x](tel:+1)', '<a>x</a>'],
    'protocol-relative' => ['[x](//evil.test)', '<a>x</a>'],
    'image' => ['![a](https://t.test/p.png)', ''],
    'strikethrough' => ['~~del~~', 'del'],
    'heading and list stay text' => ["# h\n- a", '# h - a'],
]);

it('Inline markdown escapes quotes in a link title', function (): void {
    $html = resolve(RenderInlineMarkdown::class)->handle('[a](https://e.com \'q" onmouseover="alert(1)\')');

    expect($html)->toContain('&quot;')->not->toContain('onmouseover="');
});

it('Inline markdown never builds a table', function (): void {
    expect(resolve(RenderInlineMarkdown::class)->handle("a|b\n-|-\n1|2"))->not->toContain('<table');
});
