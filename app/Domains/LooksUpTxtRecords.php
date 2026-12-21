<?php

declare(strict_types=1);

namespace App\Domains;

/**
 * The one door to DNS TXT lookups. Nothing else in the application resolves a
 * name, so tests bind a fake and no test touches the network.
 */
interface LooksUpTxtRecords
{
    /**
     * Every TXT string published at the name; an empty list when there is none
     * or the lookup fails.
     *
     * @return list<string>
     */
    public function lookup(string $name): array;
}
