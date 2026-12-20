<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

/**
 * An IPv4 or IPv6 address, or a CIDR range of either. A bare address is a
 * range of one.
 */
final readonly class IpRange implements ValidationRule
{
    public static function isValid(string $value): bool
    {
        $parts = explode('/', $value);

        if (count($parts) > 2) {
            return false;
        }

        $address = $parts[0];

        $isV4 = filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false;
        $isV6 = filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false;

        if (! $isV4 && ! $isV6) {
            return false;
        }

        if (count($parts) === 1) {
            return true;
        }

        $prefix = $parts[1];

        return ctype_digit($prefix)
            && mb_strlen($prefix) <= 3
            && (int) $prefix <= ($isV4 ? 32 : 128);
    }

    /**
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! self::isValid($value)) {
            $fail('The :attribute must be an IP address or a CIDR range.');
        }
    }
}
