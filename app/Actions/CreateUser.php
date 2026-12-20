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
     */
    public function handle(array $attributes, #[SensitiveParameter] string $password): User
    {
        return DB::transaction(function () use ($attributes, $password): User {
            $email = Str::lower(is_string($attributes['email'] ?? null) ? $attributes['email'] : '');

            $this->registration->handle($email);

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
