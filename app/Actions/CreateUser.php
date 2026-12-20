<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\User;
use App\Models\WaitlistEntry;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use SensitiveParameter;

final readonly class CreateUser
{
    public function __construct(
        private CreateOrganization $organizations,
        private AssertRegistrationAllowed $registration,
    ) {}

    /**
     * @param  array<string, mixed>  $attributes
     * @param  array{expires?: mixed, signature?: mixed}  $signedLink  the waitlist approval link's query values
     * @param  bool  $emailVerified  whether an identity provider already vouched for the address
     */
    public function handle(array $attributes, #[SensitiveParameter] string $password, array $signedLink = [], bool $emailVerified = false): User
    {
        return DB::transaction(function () use ($attributes, $password, $signedLink, $emailVerified): User {
            $email = Str::lower(is_string($attributes['email'] ?? null) ? $attributes['email'] : '');

            $this->registration->handle($email, $signedLink, $emailVerified);

            $user = User::query()->create([
                ...$attributes,
                'password' => $password,
            ]);

            WaitlistEntry::query()->where('email', $email)->delete();

            $this->organizations->handle($user, $user->name, personal: true);

            event(new Registered($user));

            return $user;
        });
    }
}
