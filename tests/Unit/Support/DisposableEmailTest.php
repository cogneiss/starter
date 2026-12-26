<?php

declare(strict_types=1);

use App\Enums\PlatformSettingKey;
use App\Support\DisposableEmail;
use App\Support\PlatformSettings;

function allowSenders(string $entries): void
{
    resolve(PlatformSettings::class)->set(PlatformSettingKey::AllowedEmailSenders, $entries);
}

it('blocks a listed domain, a subdomain and any letter case', function (string $email): void {
    expect(resolve(DisposableEmail::class)->isBlocked($email))->toBeTrue();
})->with(['ada@mailinator.com', 'Ada@MAILINATOR.com', 'ada@mail.mailinator.com', 'ada@mailinator.com.']);

it('passes a look-alike, an ordinary domain and a string without an at sign', function (string $email): void {
    expect(resolve(DisposableEmail::class)->isBlocked($email))->toBeFalse();
})->with(['ada@notmailinator.com', 'ada@example.com', 'mailinator.com']);

it('lets an admin unblock a domain, a parent domain or one address', function (): void {
    $disposable = resolve(DisposableEmail::class);

    allowSenders('mailinator.com');
    expect($disposable->isBlocked('ada@mailinator.com'))->toBeFalse()
        ->and($disposable->isBlocked('ada@sub.mailinator.com'))->toBeFalse();

    allowSenders("ada@yopmail.com\nmailinator.com");
    expect($disposable->isBlocked('ada@yopmail.com'))->toBeFalse()
        ->and($disposable->isBlocked('bob@yopmail.com'))->toBeTrue();
});

it('blocks nothing while blocking is switched off', function (): void {
    config()->set('email_blocking.enabled', false);

    expect(resolve(DisposableEmail::class)->isBlocked('ada@mailinator.com'))->toBeFalse();
});
