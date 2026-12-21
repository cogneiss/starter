<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Auth\Resolvers\DomainOrganizationResolver;
use App\Domains\DomainVerifier;
use App\Exceptions\TxtLookupFailed;
use App\Models\OrganizationDomain;
use App\Models\User;
use App\Notifications\OrganizationDomainVerificationLost;
use App\Support\OrganizationContext;
use App\Support\RowSecurity;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Notification;

/**
 * Looks the TXT record up again for every verified name. A name whose record is
 * missing `domains.recheck_max_failures` times in a row loses its verification
 * and the people who manage domains are told. Runs across every organization
 * by design: a lapsed record is a fact about DNS, not a tenant's decision.
 */
#[Description('Recheck the TXT record of every verified organization domain and drop the ones that lost it')]
#[Signature('domains:recheck')]
final class RecheckDomainsCommand extends Command
{
    private const int CHUNK = 200;

    public function handle(DomainVerifier $verifier, OrganizationContext $context): int
    {
        $checked = 0;
        $lost = 0;
        $max = config()->integer('domains.recheck_max_failures');

        RowSecurity::bypass(function () use ($verifier, $context, &$checked, &$lost, $max): void {
            OrganizationDomain::withoutOrganizationScope()
                ->with(['organization' => fn (Relation $query) => $query->withTrashed()])
                ->whereNotNull('verified_at')
                ->chunkById(self::CHUNK, function (Collection $domains) use ($verifier, $context, &$checked, &$lost, $max): void {
                    foreach ($domains as $domain) {
                        $checked++;

                        try {
                            $published = $verifier->isPublished($domain);
                        } catch (TxtLookupFailed) {
                            // The resolver failed, which says nothing about the record: no miss is counted.
                            $domain->forceFill(['last_checked_at' => now()])->save();

                            continue;
                        }

                        if ($published) {
                            $domain->forceFill(['failed_checks' => 0, 'last_checked_at' => now()])->save();

                            continue;
                        }

                        $failures = $domain->failed_checks + 1;

                        if ($failures < $max) {
                            $domain->forceFill(['failed_checks' => $failures, 'last_checked_at' => now()])->save();

                            continue;
                        }

                        $context->runAs($domain->organization, function () use ($domain, $failures): void {
                            $domain->forceFill([
                                'verified_at' => null,
                                'failed_checks' => $failures,
                                'last_checked_at' => now(),
                            ])->save();

                            Notification::send($this->managers($domain), new OrganizationDomainVerificationLost($domain->domain));
                        });

                        DomainOrganizationResolver::forget($domain->domain);

                        $lost++;
                    }
                });
        });

        $this->components->info(sprintf('Rechecked %d domain(s); %d lost verification.', $checked, $lost));

        return self::SUCCESS;
    }

    /**
     * @return Collection<int, User>
     */
    private function managers(OrganizationDomain $domain): Collection
    {
        return $domain->organization->users()
            ->get()
            ->filter(fn (User $user): bool => $user->can('domains.manage'))
            ->values();
    }
}
