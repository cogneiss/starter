<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\ImpersonationLog;
use App\Models\SupportAccessGrant;
use App\Models\User;
use App\Support\Impersonation;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Session\Session;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

final readonly class StartImpersonation
{
    public function __construct(
        private Impersonation $impersonation,
        private Request $request,
        private Session $session,
    ) {}

    /**
     * Sign the platform staff member in as another user and write the audit row
     * that makes the whole feature acceptable. When the config asks for it,
     * the target's organization must have an active support access grant.
     *
     * @throws AuthorizationException
     */
    public function handle(User $impersonator, User $target): ImpersonationLog
    {
        throw_unless($impersonator->is_super_admin, AuthorizationException::class);
        throw_if($target->is_super_admin, AuthorizationException::class);
        throw_unless($target->is_active, AuthorizationException::class);
        throw_if($this->impersonation->active(), AuthorizationException::class);
        throw_if($impersonator->is($target), AuthorizationException::class);

        $grant = SupportAccessGrant::activeFor($target->current_organization_id);

        throw_if(
            config()->boolean('impersonation.require_customer_grant') && ! $grant instanceof SupportAccessGrant,
            AuthorizationException::class,
        );

        $log = ImpersonationLog::query()->create([
            'support_access_grant_id' => $grant?->id,
            'impersonator_user_id' => $impersonator->id,
            'impersonated_user_id' => $target->id,
            'organization_id' => $target->current_organization_id,
            'started_at' => now(),
            'ip_address' => $this->request->ip(),
            'user_agent' => $this->request->userAgent(),
        ]);

        $this->impersonation->remember($impersonator, $log);

        Auth::guard('web')->login($target);

        $this->session->forget('auth.password_confirmed_at');
        $this->session->regenerate();

        return $log;
    }
}
