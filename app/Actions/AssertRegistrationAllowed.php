<?php

declare(strict_types=1);

namespace App\Actions;

use App\Enums\SignupMode;
use App\Enums\WaitlistStatus;
use App\Exceptions\RegistrationClosedException;
use App\Models\OrganizationInvitation;
use App\Models\WaitlistEntry;
use App\Support\PlatformSettings;
use Illuminate\Support\Str;

/**
 * Refuse a new account the platform's signup mode does not admit. It runs
 * inside `CreateUser`, the one place an account is created, so the register
 * form and a first social sign-in follow the same rule.
 */
final readonly class AssertRegistrationAllowed
{
    public function __construct(private PlatformSettings $settings) {}

    /**
     * @throws RegistrationClosedException
     */
    public function handle(string $email): void
    {
        $email = Str::lower($email);

        $allowed = match ($this->settings->signupMode()) {
            SignupMode::Open => true,
            SignupMode::InviteOnly => $this->hasPendingInvitation($email),
            SignupMode::Waitlist => WaitlistEntry::query()
                ->where('email', $email)
                ->where('status', WaitlistStatus::Approved)
                ->exists(),
        };

        throw_unless($allowed, RegistrationClosedException::class, 'Registration is closed.');
    }

    private function hasPendingInvitation(string $email): bool
    {
        // Unscoped on purpose: the person registering has no organization bound
        // yet, and an invitation from any organization admits them.
        return OrganizationInvitation::withoutOrganizationScope()
            ->where('email', $email)
            ->whereNull('accepted_at')
            ->where('expires_at', '>', now())
            ->exists();
    }
}
