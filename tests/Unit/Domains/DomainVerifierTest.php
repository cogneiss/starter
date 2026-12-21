<?php

declare(strict_types=1);

use App\Domains\DomainVerifier;
use App\Domains\NativeTxtLookup;
use App\Domains\NormalizeDomain;
use App\Exceptions\TxtLookupFailed;
use App\Models\OrganizationDomain;

it('accepts the published record and ignores surrounding whitespace', function (): void {
    $domain = OrganizationDomain::factory()->make(['domain' => 'acme.com', 'verification_token' => 'abc']);
    fakeTxtRecords(['_starter-verify.acme.com' => ['v=spf1 -all', '  starter-verify=abc ']]);

    expect(resolve(DomainVerifier::class)->isPublished($domain))->toBeTrue();
});

it('rejects a missing or different record', function (array $records): void {
    $domain = OrganizationDomain::factory()->make(['domain' => 'acme.com', 'verification_token' => 'abc']);
    fakeTxtRecords($records);

    expect(resolve(DomainVerifier::class)->isPublished($domain))->toBeFalse();
})->with([
    'none' => [[]],
    'wrong token' => [['_starter-verify.acme.com' => ['starter-verify=zzz']]],
    'wrong name' => [['_starter-verify.other.com' => ['starter-verify=abc']]],
]);

it('normalizes a hostname', function (string $input, ?string $expected): void {
    expect(resolve(NormalizeDomain::class)->handle($input))->toBe($expected);
})->with([
    'plain' => ['Acme.COM', 'acme.com'],
    'trailing dot' => ['acme.com.', 'acme.com'],
    'idn' => ['bücher.example', 'xn--bcher-kva.example'],
    'subdomain' => ['app.acme.com', 'app.acme.com'],
    'scheme' => ['https://acme.com', null],
    'port' => ['acme.com:8080', null],
    'path' => ['acme.com/x', null],
    'credentials' => ['me@acme.com', null],
    'ipv4' => ['10.0.0.1', null],
    'ipv6' => ['[::1]', null],
    'single label' => ['localhost', null],
    'empty' => ['', null],
    'bad label' => ['-acme.com', null],
    'underscore' => ['a_b.example.com', null],
    'empty label' => ['acme..com', null],
    'too long' => [str_repeat('a', 250).'.com', null],
    'invalid idn' => ["\u{200B}.com", null],
]);

it('reads TXT strings from the resolver and skips anything that is not one', function (): void {
    $lookup = new NativeTxtLookup(fn (string $name): array => [
        ['host' => $name, 'type' => 'TXT', 'txt' => 'one'],
        ['host' => $name, 'type' => 'A', 'ip' => '1.2.3.4'],
        ['host' => $name, 'type' => 'TXT', 'txt' => 'two'],
    ]);

    expect($lookup->lookup('x.example.com'))->toBe(['one', 'two']);
});

it('throws when the resolver fails, so a failure is not read as a missing record', function (): void {
    new NativeTxtLookup(fn (): false => false)->lookup('x.example.com');
})->throws(TxtLookupFailed::class);

it('answers with nothing when the resolver finds no record', function (): void {
    expect(new NativeTxtLookup(fn (): array => [])->lookup('x.example.com'))->toBe([]);
});
