<?php

declare(strict_types=1);

namespace App\Actions;

use Propaganistas\LaravelPhone\PhoneNumber;

final readonly class NormalizePhone
{
    /**
     * The number as E.164, or null when it is not a valid phone number. One
     * answer for both validity and storage, so the two cannot disagree.
     */
    public function handle(string $input): ?string
    {
        $number = new PhoneNumber($input, config()->string('phone.default_country'));

        return $number->isValid() ? $number->formatE164() : null;
    }
}
