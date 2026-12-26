<?php

declare(strict_types=1);

namespace App\Support;

use App\Contracts\SmsSender;
use App\Data\PhoneVerificationData;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

final readonly class PhoneVerification
{
    public function __construct(private SmsSender $sender) {}

    /**
     * The config switch and a driver that may be used here.
     */
    public function enabled(): bool
    {
        return config()->boolean('phone.verification.enabled') && $this->sender->isAvailable();
    }

    public function codeKey(User $user): string
    {
        return 'phone-code:'.$user->id;
    }

    /**
     * Null when the feature is off or the person has no number.
     */
    public function summary(User $user): ?PhoneVerificationData
    {
        if (! $this->enabled() || $user->phone === null) {
            return null;
        }

        return new PhoneVerificationData(
            verified: $user->phone_verified_at !== null,
            code_pending: Cache::has($this->codeKey($user)),
        );
    }
}
