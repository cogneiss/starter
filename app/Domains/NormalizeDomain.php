<?php

declare(strict_types=1);

namespace App\Domains;

use Illuminate\Support\Str;

/**
 * Turns what a person typed into the hostname that is stored, or null when it
 * is not a plain hostname: no scheme, port, path, credentials or IP address.
 */
final readonly class NormalizeDomain
{
    public function handle(string $input): ?string
    {
        $name = Str::lower(mb_trim($input));
        $name = mb_rtrim($name, '.');

        if ($name === '' || preg_match('/[\s\/:@?#\\\\]/u', $name) === 1) {
            return null;
        }

        $ascii = idn_to_ascii($name, IDNA_NONTRANSITIONAL_TO_ASCII, INTL_IDNA_VARIANT_UTS46);

        if ($ascii === false || mb_strlen($ascii) > 253) {
            return null;
        }

        if (filter_var($ascii, FILTER_VALIDATE_IP) !== false || preg_match('/^[0-9.]+$/', $ascii) === 1) {
            return null;
        }

        $labels = explode('.', $ascii);

        if (count($labels) < 2) {
            return null;
        }

        foreach ($labels as $label) {
            if (preg_match('/^[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?$/', $label) !== 1) {
                return null;
            }
        }

        return $ascii;
    }
}
