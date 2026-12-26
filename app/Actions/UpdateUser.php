<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\User;

final readonly class UpdateUser
{
    public function __construct(private NormalizePhone $normalizePhone) {}

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function handle(User $user, array $attributes): void
    {
        if (array_key_exists('phone', $attributes)) {
            $attributes['phone'] = is_string($attributes['phone']) ? $this->normalizePhone->handle($attributes['phone']) : null;

            if ($attributes['phone'] !== $user->phone) {
                $attributes['phone_verified_at'] = null;
            }
        }

        $emailChanged = isset($attributes['email']) && $user->email !== $attributes['email'];

        $user->update([
            ...$attributes,
            ...($emailChanged ? ['email_verified_at' => null] : []),
        ]);

        if ($emailChanged) {
            $user->sendEmailVerificationNotification();
        }
    }
}
