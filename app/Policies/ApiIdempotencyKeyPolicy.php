<?php

declare(strict_types=1);

namespace App\Policies;

/**
 * Idempotency keys are written and replayed by EnforceIdempotencyKey and swept
 * by api:prune-idempotency-keys. No user reads, lists or edits them, so the
 * policy grants nothing and every ability is denied.
 */
final readonly class ApiIdempotencyKeyPolicy {}
