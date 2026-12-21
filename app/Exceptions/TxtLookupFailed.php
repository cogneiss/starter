<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * The resolver could not answer (timeout, SERVFAIL). Not the same as "no such
 * record": a caller must not treat it as proof the record is gone.
 */
final class TxtLookupFailed extends RuntimeException {}
