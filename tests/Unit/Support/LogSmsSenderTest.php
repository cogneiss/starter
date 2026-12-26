<?php

declare(strict_types=1);

use App\Support\Sms\LogSmsSender;
use Illuminate\Support\Facades\Log;

it('writes the message to the log', function (): void {
    Log::spy();

    new LogSmsSender()->send('+31612345678', 'Acme code: 123456.');

    Log::shouldHaveReceived('info')->once()->with(
        'SMS not sent, the log driver is active.',
        ['to' => '+31612345678', 'message' => 'Acme code: 123456.'],
    );
});

it('is available outside production and unavailable in production', function (): void {
    expect(new LogSmsSender()->isAvailable())->toBeTrue();

    app()->detectEnvironment(fn (): string => 'production');

    expect(new LogSmsSender()->isAvailable())->toBeFalse();
});
