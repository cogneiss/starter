<?php

declare(strict_types=1);

namespace App\Domains;

use App\Exceptions\TxtLookupFailed;
use App\Models\OrganizationDomain;

/**
 * Decides whether a claim's TXT record is published. The comparison is
 * constant-time, and the answer is a bare boolean: a caller never learns why
 * it was false.
 */
final readonly class DomainVerifier
{
    public function __construct(private LooksUpTxtRecords $lookup) {}

    /**
     * @throws TxtLookupFailed when the resolver could not answer, which is not a missing record
     */
    public function isPublished(OrganizationDomain $domain): bool
    {
        $expected = $domain->recordValue();
        $found = false;

        foreach ($this->lookup->lookup($domain->recordName()) as $value) {
            // No early exit: every record is compared so timing does not depend on position.
            $found = hash_equals($expected, mb_trim($value)) || $found;
        }

        return $found;
    }
}
