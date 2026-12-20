<?php

declare(strict_types=1);

use App\Actions\ExtractNamedFeatures;
use App\Actions\InjectFeatureAnchors;

it('ExtractNamedFeatures reads table cells and bold terms, skipping fences and headers', function (): void {
    $body = implode("\n", [
        '| Feature | Details |',
        '| --- | --- |',
        '| `Passkeys` | one |',
        '| [Link](/x) | two |',
        '|  | blank |',
        '',
        '- **Passkeys** — again',
        '1. **Two-factor:** codes',
        '- plain item',
        '```',
        '- **Fenced** — skipped',
        '| a | b |',
        '```',
    ]);

    expect(resolve(ExtractNamedFeatures::class)->handle($body))->toBe([
        ['name' => 'Passkeys', 'anchor' => 'passkeys'],
        ['name' => 'Link', 'anchor' => 'link'],
        ['name' => 'Passkeys', 'anchor' => 'passkeys-2'],
        ['name' => 'Two-factor:', 'anchor' => 'two-factor'],
    ]);
});

it('InjectFeatureAnchors puts ids on matching cells and list items only', function (): void {
    $html = '<table><tr><td>Passkeys</td><td>x</td></tr><tr><td>Other</td></tr></table>'
        .'<ul><li><strong>Magic &amp; link</strong> text</li><li><p><strong>Loose</strong></p></li></ul>';

    $features = [
        ['name' => 'Passkeys', 'anchor' => 'passkeys'],
        ['name' => 'Magic & link', 'anchor' => 'magic-link'],
        ['name' => 'Loose', 'anchor' => 'loose'],
    ];

    $result = resolve(InjectFeatureAnchors::class)->handle($html, $features);

    expect($result)->toContain('<td id="passkeys">Passkeys</td>', '<li id="magic-link"><strong>Magic &amp; link</strong>', '<li id="loose"><p><strong>Loose</strong>')
        ->and($result)->toContain('<td>Other</td>')
        ->and(resolve(InjectFeatureAnchors::class)->handle($html, []))->toBe($html);
});
