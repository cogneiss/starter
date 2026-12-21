<?php

declare(strict_types=1);

namespace App\Domains;

use App\Exceptions\TxtLookupFailed;
use Closure;

/**
 * Resolver-backed lookup. The system resolver follows a CNAME at the name the
 * way any client does, and nothing more: this class adds no recursion of its own.
 *
 * Known limit: `dns_get_record` has no timeout parameter, so a slow resolver
 * holds the request for the system resolver timeout. Upgrade path: a resolver
 * library with an explicit timeout behind this same interface.
 */
final readonly class NativeTxtLookup implements LooksUpTxtRecords
{
    /** @var Closure(string): (array<int, array<mixed>>|false) */
    private Closure $resolver;

    /**
     * @param  (Closure(string): (array<int, array<mixed>>|false))|null  $resolver  Tests inject one; the default asks the system resolver.
     */
    public function __construct(?Closure $resolver = null)
    {
        $this->resolver = $resolver ?? static fn (string $name): array|false => @dns_get_record($name, DNS_TXT);
    }

    /**
     * @throws TxtLookupFailed
     */
    public function lookup(string $name): array
    {
        $records = ($this->resolver)($name);

        throw_if($records === false, TxtLookupFailed::class, 'The resolver could not answer for '.$name);

        $values = [];

        foreach ($records as $record) {
            if (isset($record['txt']) && is_string($record['txt'])) {
                $values[] = $record['txt'];
            }
        }

        return $values;
    }
}
