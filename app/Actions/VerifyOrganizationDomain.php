<?php

declare(strict_types=1);

namespace App\Actions;

use App\Domains\DomainVerifier;
use App\Exceptions\TxtLookupFailed;
use App\Models\OrganizationDomain;
use App\Support\RowSecurity;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

final readonly class VerifyOrganizationDomain
{
    public function __construct(private DomainVerifier $verifier) {}

    /**
     * Checks the TXT record and, when it is published and no other organization
     * holds the name verified, stamps the claim. A missing record and a name
     * another organization holds fail with the same message, so the response
     * never says who holds a domain. Rate limited per organization.
     *
     * @throws ValidationException
     * @throws ThrottleRequestsException
     */
    public function handle(OrganizationDomain $domain): OrganizationDomain
    {
        $key = 'domain-verify:'.$domain->organization_id;

        throw_if(RateLimiter::tooManyAttempts($key, config()->integer('domains.verify_attempts_per_hour')), ThrottleRequestsException::class);

        RateLimiter::increment($key, 3600);

        if ($domain->isVerified()) {
            return $domain;
        }

        $verified = $this->isPublished($domain) && $this->claim($domain);

        $domain->forceFill(['last_checked_at' => now()])->save();

        if (! $verified) {
            throw ValidationException::withMessages(['domain' => __('ui.organization_domains.verify_failed')]);
        }

        return $domain;
    }

    private function isPublished(OrganizationDomain $domain): bool
    {
        try {
            return $this->verifier->isPublished($domain);
        } catch (TxtLookupFailed $txtLookupFailed) {
            // A resolver outage reads as "not verified yet"; the person can try again.
            report($txtLookupFailed);

            return false;
        }
    }

    /**
     * Stamps the claim unless another organization already holds the name. The
     * check crosses organizations on purpose, so it runs past the scope and the
     * row-level policy; the partial unique index settles two organizations
     * verifying in the same second, and the loser gets the same message.
     */
    private function claim(OrganizationDomain $domain): bool
    {
        // Cross-organization on purpose: who holds a verified name is global.
        $taken = RowSecurity::bypass(fn (): bool => OrganizationDomain::withoutOrganizationScope()
            ->where('domain', $domain->domain)
            ->where('purpose', $domain->purpose)
            ->whereNotNull('verified_at')
            ->exists());

        if ($taken) {
            return false;
        }

        try {
            DB::transaction(fn () => $domain->forceFill(['verified_at' => now(), 'failed_checks' => 0])->save());
        } catch (UniqueConstraintViolationException) {
            $domain->forceFill(['verified_at' => null]);

            return false;
        }

        return true;
    }
}
