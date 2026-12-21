<?php

declare(strict_types=1);

namespace App\Actions;

use App\Enums\SignupMode;
use App\Enums\WaitlistStatus;
use App\Exceptions\RegistrationClosedException;
use App\Models\OrganizationInvitation;
use App\Models\WaitlistEntry;
use App\Support\PlatformSettings;
use App\Support\RowSecurity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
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
     * In waitlist mode an approved entry is not enough on its own: anybody can
     * type an approved address, so the register form must also carry the signed
     * link that was mailed to it. A provider that vouches for the address
     * (`$emailVerified`, the OAuth path) proves ownership the same way. A
     * missing or wrong proof fails exactly like an unknown address, so the
     * response never says which addresses are approved.
     *
     * Invite-only mode follows the same rule: a typed address is not enough, so
     * the register form must carry the token from the invitation mail, and a
     * provider-verified address with a pending invitation proves ownership too.
     * A waitlist never admits on an invitation.
     *
     * @param  array{expires?: mixed, signature?: mixed}  $signedLink
     *
     * @throws RegistrationClosedException
     */
    public function handle(string $email, array $signedLink = [], bool $emailVerified = false, ?string $invitationToken = null): void
    {
        $email = Str::lower($email);

        $allowed = match ($this->settings->signupMode()) {
            SignupMode::Open => true,
            SignupMode::InviteOnly => $this->invitationForToken($email, $invitationToken) instanceof OrganizationInvitation
                || ($emailVerified && $this->hasPendingInvitation($email)),
            SignupMode::Waitlist => WaitlistEntry::query()
                ->where('email', $email)
                ->where('status', WaitlistStatus::Approved)
                ->exists() && ($emailVerified || $this->hasValidApprovalLink($email, $signedLink)),
        };

        throw_unless($allowed, RegistrationClosedException::class, 'Registration is closed.');
    }

    /**
     * The pending invitation a raw token opens for this address, or null. The
     * token is looked up by its hash and the address must match the one the
     * invitation was sent to.
     */
    public function invitationForToken(string $email, ?string $token): ?OrganizationInvitation
    {
        if ($token === null || $token === '') {
            return null;
        }

        $invitation = OrganizationInvitation::findByToken($token);

        if (! $invitation instanceof OrganizationInvitation || ! $invitation->isPending()) {
            return null;
        }

        return hash_equals(Str::lower($invitation->email), Str::lower($email)) ? $invitation : null;
    }

    /**
     * Rebuilds the mailed URL for this address and checks its signature and
     * expiry, so a link signed for another address never admits this one.
     *
     * @param  array{expires?: mixed, signature?: mixed}  $signedLink
     */
    private function hasValidApprovalLink(string $email, array $signedLink): bool
    {
        $expires = $signedLink['expires'] ?? null;
        $signature = $signedLink['signature'] ?? null;

        if (! is_scalar($expires) || ! is_string($signature)) {
            return false;
        }

        return URL::hasValidSignature(Request::create(route('register', [
            'email' => $email,
            'expires' => $expires,
            'signature' => $signature,
        ])));
    }

    private function hasPendingInvitation(string $email): bool
    {
        // Unscoped on purpose: the person registering has no organization bound
        // yet, and an invitation from any organization admits them.
        return RowSecurity::bypass(fn (): bool => OrganizationInvitation::withoutOrganizationScope()
            ->where('email', $email)
            ->whereNull('accepted_at')
            ->where('expires_at', '>', now())
            ->exists());
    }
}
