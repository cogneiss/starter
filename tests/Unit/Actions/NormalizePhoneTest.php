<?php

declare(strict_types=1);

use App\Actions\NormalizePhone;

it('turns a spaced international number into E.164', function (): void {
    expect(resolve(NormalizePhone::class)->handle('+31 6 1234 5678'))->toBe('+31612345678');
});

it('refuses a national number while no default country is set', function (): void {
    config()->set('phone.default_country', '');

    expect(resolve(NormalizePhone::class)->handle('(201) 555-0123'))->toBeNull();
});

it('accepts a national number of the default country and still an international one', function (): void {
    config()->set('phone.default_country', 'US');

    expect(resolve(NormalizePhone::class)->handle('(201) 555-0123'))->toBe('+12015550123')
        ->and(resolve(NormalizePhone::class)->handle('+31 6 1234 5678'))->toBe('+31612345678');
});

it('accepts a landline', function (): void {
    expect(resolve(NormalizePhone::class)->handle('+44 121 234 5678'))->toBe('+441212345678');
});

it('returns null for input that is not a phone number', function (string $input, string $country): void {
    config()->set('phone.default_country', $country);

    expect(resolve(NormalizePhone::class)->handle($input))->toBeNull();
})->with([
    'words' => ['not a phone', ''],
    'country code only' => ['+1', ''],
    'unknown country with a national number' => ['6 1234 5678', 'ZZ'],
]);
