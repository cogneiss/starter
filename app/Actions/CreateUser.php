<?php

declare(strict_types=1);

namespace App\Actions;

use App\Exceptions\DisposableEmailException;
use App\Models\OrganizationInvitation;
use App\Models\User;
use App\Models\WaitlistEntry;
use App\Support\DisposableEmail;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use SensitiveParameter;

final readonly class CreateUser
{
    public function __construct(
        private CreateOrganization $organizations,
        private AssertRegistrationAllowed $registration,
        private AcceptOrganizationInvitation $invitations,
        private RecordLegalAcceptance $legal,
        private DisposableEmail $disposable,
    ) {}

    /**
     * @param  array<string, mixed>  $attributes
     * @param  array{expires?: mixed, signature?: mixed}  $signedLink  the waitlist approval link's query values
     * @param  bool  $emailVerified  whether an identity provider already vouched for the address
     * @param  string|null  $invitationToken  the raw token from an invitation mail; accepting it joins the invited organization
     */
    public function handle(array $attributes, #[SensitiveParameter] string $password, array $signedLink = [], bool $emailVerified = false, #[SensitiveParameter] ?string $invitationToken = null): User
    {
        return DB::transaction(function () use ($attributes, $password, $signedLink, $emailVerified, $invitationToken): User {
            $email = Str::lower(is_string($attributes['email'] ?? null) ? $attributes['email'] : '');

            throw_if($this->disposable->isBlocked($email), DisposableEmailException::class);

            $this->registration->handle($email, $signedLink, $emailVerified, $invitationToken);

            $user = User::query()->create([
                ...$attributes,
                'password' => $password,
            ]);

            $this->legal->handle($user);

            WaitlistEntry::query()->where('email', $email)->delete();

            $this->organizations->handle($user, $user->name, personal: true);

            $invitation = $this->registration->invitationForToken($email, $invitationToken);

            if ($invitation instanceof OrganizationInvitation) {
                $this->invitations->handle($invitation, $user);
            }

            event(new Registered($user));

            return $user;
        });
    }
}
