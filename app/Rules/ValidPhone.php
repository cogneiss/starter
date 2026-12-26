<?php

declare(strict_types=1);

namespace App\Rules;

use App\Actions\NormalizePhone;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

final readonly class ValidPhone implements ValidationRule
{
    /**
     * A value that is not a string passes: the `string` rule refuses it.
     *
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && resolve(NormalizePhone::class)->handle($value) === null) {
            $fail(__('ui.phone.invalid'));
        }
    }
}
