<?php

declare(strict_types=1);

namespace App\Rules;

use App\Support\DisposableEmail;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

final readonly class NotDisposableEmail implements ValidationRule
{
    /**
     * A value that is not a string passes: `ValidEmail` already refuses it.
     *
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && resolve(DisposableEmail::class)->isBlocked($value)) {
            $fail(__('ui.email_blocking.refused'));
        }
    }
}
