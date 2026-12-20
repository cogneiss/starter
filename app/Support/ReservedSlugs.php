<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * Names an organization slug may not take: the configured host labels plus the
 * first path segment of every registered route, so a new route reserves its
 * own name without anyone editing a list.
 */
final readonly class ReservedSlugs
{
    public function has(string $slug): bool
    {
        return in_array(Str::lower($slug), $this->all(), true);
    }

    /**
     * @return list<string>
     */
    public function all(): array
    {
        $segments = array_map(
            fn (\Illuminate\Routing\Route $route): string => Str::lower(Str::before($route->uri(), '/')),
            Route::getRoutes()->getRoutes(),
        );

        $names = [];

        foreach (config()->array('organizations.reserved_slugs') as $name) {
            if (is_string($name)) {
                $names[] = Str::lower($name);
            }
        }

        return array_values(array_unique([
            ...$names,
            ...array_filter($segments, fn (string $segment): bool => $segment !== '' && ! str_contains($segment, '{')),
        ]));
    }
}
