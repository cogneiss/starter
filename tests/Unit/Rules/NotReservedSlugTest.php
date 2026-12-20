<?php

declare(strict_types=1);

use App\Rules\NotReservedSlug;
use App\Support\ReservedSlugs;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Validator;

function slugFails(mixed $slug): bool
{
    return Validator::make(['slug' => $slug], ['slug' => [resolve(NotReservedSlug::class)]])->fails();
}

it('refuses a configured host label regardless of case', function (string $slug): void {
    expect(slugFails($slug))->toBeTrue();
})->with(['admin', 'Admin', 'WWW', 'api', 'cdn']);

it('refuses the first path segment of a registered route', function (): void {
    Route::get('/zebra-crossing/{id}', fn (): string => 'ok');

    expect(slugFails('zebra-crossing'))->toBeTrue();
});

it('ignores route parameters', function (): void {
    Route::get('/{wildcard}/thing', fn (): string => 'ok');

    expect(resolve(ReservedSlugs::class)->all())->not->toContain('{wildcard}');
});

it('allows an ordinary slug', function (): void {
    expect(slugFails('acme-corp'))->toBeFalse();
});

it('does not fail a non-string value', function (): void {
    expect(slugFails(42))->toBeFalse();
});
