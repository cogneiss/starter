<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\HostKind;
use App\Models\Organization;

/**
 * The one place that builds an organization's address. It reads `app.url` and
 * the stored slug only, never the request host or a header.
 */
final readonly class OrganizationUrl
{
    public function __construct(private HostClassifier $classifier) {}

    /**
     * The path on the organization's subdomain, or null when its slug cannot be
     * served as a host label.
     */
    public function to(Organization $organization, string $path): ?string
    {
        $slug = $organization->slug;
        $app = parse_url(config()->string('app.url'));
        $host = $slug.'.'.($app['host'] ?? '');

        $servable = preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/D', $slug) === 1
            && mb_strlen($slug) <= 63
            && $this->classifier->classify($host) === HostKind::OrganizationSubdomain;

        if (! $servable) {
            return null;
        }

        $port = isset($app['port']) ? ':'.$app['port'] : '';

        return ($app['scheme'] ?? 'https').'://'.$host.$port.$path;
    }
}
