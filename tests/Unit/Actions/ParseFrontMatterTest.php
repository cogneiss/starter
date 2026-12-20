<?php

declare(strict_types=1);

use App\Actions\ParseFrontMatter;

it('splits the front matter from the body', function (): void {
    expect((new ParseFrontMatter)->handle("---\ntitle: Hi\n---\n\nBody\n"))->toBe([['title' => 'Hi'], 'Body']);
});

it('returns null without front matter', function (): void {
    expect((new ParseFrontMatter)->handle("# Just a heading\n"))->toBeNull();
});

it('returns null for malformed yaml and for yaml that is not a map', function (string $contents): void {
    expect((new ParseFrontMatter)->handle($contents))->toBeNull();
})->with([
    "---\ntitle: [unclosed\n---\nBody",
    "---\njust a string\n---\nBody",
]);

it('keeps a later horizontal rule in the body', function (): void {
    expect((new ParseFrontMatter)->handle("---\ntitle: Hi\n---\n\nOne\n\n---\n\nTwo\n"))->toBe([['title' => 'Hi'], "One\n\n---\n\nTwo"]);
});
