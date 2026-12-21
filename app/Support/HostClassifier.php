<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\HostKind;
use Illuminate\Support\Str;

/**
 * The one place that decides what a request host is. A host check anywhere
 * else goes through here, never through string matching on `app.url`.
 */
final readonly class HostClassifier
{
    public function __construct(private ReservedSlugs $reservedSlugs) {}

    public function classify(string $host): HostKind
    {
        $host = $this->normalize($host);

        if ($host === '' || $this->isIpLiteral($host)) {
            return HostKind::Unknown;
        }

        $apexHosts = $this->apexHosts();

        if (in_array($host, $apexHosts, true)) {
            return HostKind::Apex;
        }

        foreach ($apexHosts as $apexHost) {
            if (Str::endsWith($host, '.'.$apexHost)) {
                $label = Str::beforeLast($host, '.'.$apexHost);

                return str_contains($label, '.') || $this->reservedSlugs->has($label)
                    ? HostKind::Unknown
                    : HostKind::OrganizationSubdomain;
            }
        }

        return HostKind::CustomDomain;
    }

    /**
     * Lower-cased, without a port or a trailing dot.
     */
    private function normalize(string $host): string
    {
        $host = Str::lower(mb_trim($host));
        $host = str_starts_with($host, '[')
            ? Str::before($host, ']').']'
            : Str::before($host, ':');

        return mb_rtrim($host, '.');
    }

    private function isIpLiteral(string $host): bool
    {
        return filter_var(mb_trim($host, '[]'), FILTER_VALIDATE_IP) !== false;
    }

    /**
     * The host of `app.url` is always an apex host; `organizations.apex_hosts`
     * adds others (`www.`, a marketing host).
     *
     * @return list<string>
     */
    private function apexHosts(): array
    {
        $hosts = [(string) parse_url(config()->string('app.url'), PHP_URL_HOST)];

        foreach (config()->array('organizations.apex_hosts') as $host) {
            if (is_string($host)) {
                $hosts[] = $host;
            }
        }

        return array_values(array_filter(array_map($this->normalize(...), $hosts), fn (string $host): bool => $host !== ''));
    }
}
