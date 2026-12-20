<?php

declare(strict_types=1);

namespace App\Rules;

use App\Support\ReservedSlugs;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * An organization slug cannot be a name the application already uses for a
 * host label or a URL.
 */
final readonly class NotReservedSlug implements ValidationRule
{
    public function __construct(private ReservedSlugs $reserved) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && $this->reserved->has($value)) {
            $fail('ui.reserved_slug.message')->translate();
        }
    }
}
