<?php

declare(strict_types=1);

use App\Rules\IpRange;

it('accepts an address or a range of either family', function (string $value): void {
    expect(IpRange::isValid($value))->toBeTrue();
})->with([
    '203.0.113.7',
    '203.0.113.0/24',
    '0.0.0.0/0',
    '10.0.0.0/32',
    '2001:db8::1',
    '2001:db8::/32',
    '::1/128',
]);

it('refuses anything else', function (string $value): void {
    expect(IpRange::isValid($value))->toBeFalse();
})->with([
    '',
    'not-an-ip',
    '203.0.113.0/33',
    '2001:db8::/129',
    '203.0.113.0/',
    '203.0.113.0/-1',
    '203.0.113.0/2a',
    '203.0.113.0/24/8',
    '256.0.0.1',
    '203.0.113.0/0024',
]);

it('fails validation with a message for a bad value and a non-string', function (mixed $value): void {
    $failures = [];

    new IpRange()->validate('cidr', $value, function (string $message) use (&$failures): void {
        $failures[] = $message;
    });

    expect($failures)->toHaveCount(1);
})->with(['nope', 12, null]);

it('passes a valid value without a failure', function (): void {
    $failed = false;

    new IpRange()->validate('cidr', '10.0.0.0/8', function () use (&$failed): void {
        $failed = true;
    });

    expect($failed)->toBeFalse();
});
