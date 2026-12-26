<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\User;
use App\Support\PhoneVerification;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

final readonly class VerifyPhone
{
    public function __construct(private PhoneVerification $verification) {}

    /**
     * @throws ValidationException
     */
    public function handle(User $user, string $code): void
    {
        $codeKey = $this->verification->codeKey($user);
        $attemptsKey = 'phone-code:attempts:'.$user->id;

        $attempts = RateLimiter::increment($attemptsKey, config()->integer('phone.verification.code_minutes') * 60);

        if ($attempts > config()->integer('phone.verification.max_attempts')) {
            Cache::forget($codeKey);

            throw ValidationException::withMessages(['code' => __('ui.phone.too_many_tries')]);
        }

        $hash = Cache::get($codeKey);
        $phone = $user->phone;

        // One message for wrong and expired, and a lost cache entry refuses.
        if (! is_string($hash) || $phone === null || ! Hash::check($phone.'|'.$code, $hash)) {
            throw ValidationException::withMessages(['code' => __('ui.phone.wrong_code')]);
        }

        Cache::forget($codeKey);
        RateLimiter::clear($attemptsKey);

        // The where stops a number changed in a parallel request from being marked.
        User::query()->whereKey($user->id)->where('phone', $phone)->update(['phone_verified_at' => now()]);
    }
}
