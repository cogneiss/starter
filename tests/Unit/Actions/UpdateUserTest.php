<?php

declare(strict_types=1);

use App\Actions\UpdateUser;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Notification;

it('may update a user', function (): void {
    $user = User::factory()->create([
        'name' => 'Old Name',
        'email' => 'old@email.com',
    ]);

    $action = resolve(UpdateUser::class);

    $action->handle($user, [
        'name' => 'New Name',
    ]);

    expect($user->refresh()->name)->toBe('New Name')
        ->and($user->email)->toBe('old@email.com');
});

it('resets email verification and sends notification when email changes', function (): void {
    Notification::fake();

    $user = User::factory()->create([
        'email' => 'old@email.com',
        'email_verified_at' => now(),
    ]);

    expect($user->email_verified_at)->not->toBeNull();

    $action = resolve(UpdateUser::class);

    $action->handle($user, [
        'email' => 'new@email.com',
    ]);

    expect($user->refresh()->email)->toBe('new@email.com')
        ->and($user->email_verified_at)->toBeNull();

    Notification::assertSentTo($user, VerifyEmail::class);
});

it('keeps email verification and does not send notification when email stays the same', function (): void {
    Notification::fake();

    $verifiedAt = now();

    $user = User::factory()->create([
        'email' => 'same@email.com',
        'email_verified_at' => $verifiedAt,
    ]);

    $action = resolve(UpdateUser::class);

    $action->handle($user, [
        'email' => 'same@email.com',
        'name' => 'Updated Name',
    ]);

    expect($user->refresh()->email_verified_at)->not->toBeNull()
        ->and($user->name)->toBe('Updated Name');

    Notification::assertNotSentTo($user, VerifyEmail::class);
});

it('stores a phone number as E.164', function (): void {
    $user = User::factory()->create();

    resolve(UpdateUser::class)->handle($user, ['phone' => '+31 6 1234 5678']);

    expect($user->refresh()->phone)->toBe('+31612345678');
});

it('clears the phone number when null is given', function (): void {
    $user = User::factory()->create(['phone' => '+31612345678']);

    resolve(UpdateUser::class)->handle($user, ['phone' => null]);

    expect($user->refresh()->phone)->toBeNull();
});

it('clears the verified flag when the number changes and keeps it otherwise', function (): void {
    $user = User::factory()->create(['phone' => '+31612345678', 'phone_verified_at' => now()]);

    resolve(UpdateUser::class)->handle($user, ['phone' => '+31 6 1234 5678']);

    expect($user->refresh()->phone_verified_at)->not->toBeNull();

    resolve(UpdateUser::class)->handle($user, ['phone' => '+31687654321']);

    expect($user->refresh()->phone_verified_at)->toBeNull();
});

it('leaves the phone number alone when the key is absent', function (): void {
    $user = User::factory()->create(['phone' => '+31612345678']);

    resolve(UpdateUser::class)->handle($user, ['name' => 'Only A Name']);

    expect($user->refresh()->phone)->toBe('+31612345678');
});
