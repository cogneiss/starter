<?php

declare(strict_types=1);

use App\Rules\ValidPhone;

function phoneRuleFailure(mixed $value): ?string
{
    $message = null;

    new ValidPhone()->validate('phone', $value, function (string $key) use (&$message): void {
        $message = $key;
    });

    return $message;
}

it('passes a good number', function (): void {
    expect(phoneRuleFailure('+31 6 12345678'))->toBeNull();
});

it('fails a bad number with the phone message', function (): void {
    expect(phoneRuleFailure('not a phone'))->toBe(__('ui.phone.invalid'));
});

it('leaves a value that is not a string to the string rule', function (): void {
    expect(phoneRuleFailure(12345))->toBeNull();
});
