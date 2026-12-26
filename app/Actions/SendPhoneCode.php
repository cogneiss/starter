<?php

declare(strict_types=1);

namespace App\Actions;

use App\Contracts\SmsSender;
use App\Models\User;
use App\Support\PhoneVerification;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Propaganistas\LaravelPhone\PhoneNumber;

final readonly class SendPhoneCode
{
    public function __construct(private SmsSender $sender, private PhoneVerification $verification) {}

    /**
     * @throws ValidationException
     */
    public function handle(User $user, string $ip): void
    {
        $phone = $user->phone;

        if ($phone === null || $user->phone_verified_at !== null) {
            throw ValidationException::withMessages(['phone' => __('ui.phone.nothing_to_verify')]);
        }

        // Codes stay away from landlines and premium-rate numbers.
        if (! new PhoneNumber($phone)->isOfType('mobile')) {
            throw ValidationException::withMessages(['phone' => __('ui.phone.not_mobile')]);
        }

        $this->enforceLimits($user, $phone, $ip);

        $code = (string) random_int(100000, 999999);

        $this->sender->send($phone, __('ui.phone.message', [
            'app' => config()->string('app.name'),
            'code' => $code,
            'minutes' => config()->integer('phone.verification.code_minutes'),
        ]));

        // The hash covers the number, so a code for the old number cannot
        // confirm a new one.
        Cache::put(
            $this->verification->codeKey($user),
            Hash::make($phone.'|'.$code),
            now()->addMinutes(config()->integer('phone.verification.code_minutes')),
        );

        RateLimiter::clear('phone-code:attempts:'.$user->id);
    }

    /**
     * Increment first and compare the returned count, so two parallel requests
     * cannot both pass. The first refusal stops the rest, so a person on
     * cooldown does not use up the daily cap. The number, IP and day counters
     * are platform-wide on purpose. The number is hashed because the default
     * cache is a database table and must not hold phone numbers.
     *
     * @throws ValidationException
     */
    private function enforceLimits(User $user, string $phone, string $ip): void
    {
        $cooldownKey = 'phone-code:cooldown:'.$user->id;

        if (RateLimiter::increment($cooldownKey, config()->integer('phone.verification.resend_seconds')) > 1) {
            throw ValidationException::withMessages(['phone' => __('ui.phone.wait', [
                'seconds' => RateLimiter::availableIn($cooldownKey),
            ])]);
        }

        $limits = [
            'phone-code:number:'.hash_hmac('sha256', $phone, config()->string('app.key')) => [config()->integer('phone.verification.max_sends_per_number_per_hour'), 3600],
            'phone-code:ip:'.$ip => [config()->integer('phone.verification.max_sends_per_ip_per_day'), 86400],
            'phone-code:day' => [config()->integer('phone.verification.max_sends_per_day'), 86400],
        ];

        foreach ($limits as $key => [$max, $decay]) {
            if (RateLimiter::increment($key, $decay) > $max) {
                throw ValidationException::withMessages(['phone' => __('ui.phone.too_many')]);
            }
        }
    }
}
