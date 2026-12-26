<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Whether an address belongs to a throwaway inbox. An address the admin
 * unblocked passes: first by exact address, then by its domain or any parent
 * domain, and only then is the domain checked against `config/email_blocking.php`.
 */
final readonly class DisposableEmail
{
    public function __construct(private PlatformSettings $settings) {}

    public function isBlocked(string $email): bool
    {
        if (! config()->boolean('email_blocking.enabled')) {
            return false;
        }

        $email = mb_rtrim(Str::lower($email), '.');

        if (! str_contains($email, '@')) {
            return false;
        }

        $email = Str::beforeLast($email, '@').'@'.$this->asciiDomain(Str::afterLast($email, '@'));

        $allowed = $this->settings->allowedEmailSenders();

        if (in_array($email, $allowed, true)) {
            return false;
        }

        $blocked = false;

        foreach ($this->domains(Str::afterLast($email, '@')) as $domain) {
            if (in_array($domain, $allowed, true)) {
                return false;
            }

            $blocked = $blocked || in_array($domain, config()->array('email_blocking.domains'), true);
        }

        return $blocked;
    }

    /**
     * The domain as DNS sees it, so fullwidth letters and ideographic dots
     * cannot hide a listed domain. A name the conversion refuses stays as is.
     */
    private function asciiDomain(string $domain): string
    {
        $ascii = idn_to_ascii($domain, IDNA_NONTRANSITIONAL_TO_ASCII, INTL_IDNA_VARIANT_UTS46);

        return $ascii === false ? $domain : mb_rtrim($ascii, '.');
    }

    /**
     * The domain followed by each parent that still has a dot.
     *
     * @return list<string>
     */
    private function domains(string $domain): array
    {
        $domains = [];

        while (str_contains($domain, '.')) {
            $domains[] = $domain;
            $domain = Str::after($domain, '.');
        }

        return $domains;
    }
}
