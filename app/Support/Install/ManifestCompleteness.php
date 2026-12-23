<?php

declare(strict_types=1);

namespace App\Support\Install;

use Illuminate\Support\Facades\File;
use Symfony\Component\Finder\SplFileInfo;

/**
 * Finds the files a layer of `config/install.php` forgot: those still naming
 * one of its `symbols` once the layer has deleted and cut what it lists. What
 * the `self` layer deletes counts as covered, since it never outlives the
 * install. The match is a case-sensitive fixed string, as `rg -F` would do it.
 */
final readonly class ManifestCompleteness
{
    private const array ROOTS = ['app', 'bootstrap', 'config', 'routes', 'resources/js', 'database', 'tests'];

    /** Git-ignored output that is rebuilt from the sources above. */
    private const array GENERATED = ['bootstrap/cache', 'bootstrap/ssr', 'resources/js/actions', 'resources/js/routes', 'resources/js/wayfinder'];

    /**
     * @param  array<mixed>  $layers  The `install.layers` manifest.
     * @return list<string>
     */
    public function uncovered(string $root, array $layers, string $layer): array
    {
        $symbols = $this->strings(data_get($layers, "{$layer}.symbols"));
        $pruner = new Pruner($root, $layers);
        $uncovered = [];

        foreach ($this->remaining($root, $layers, $layer) as $path => $file) {
            $contents = $pruner->preview($layer, $path, $file->getContents());

            if (array_any($symbols, static fn (string $symbol): bool => str_contains($contents, $symbol))) {
                $uncovered[] = $path;
            }
        }

        sort($uncovered);

        return $uncovered;
    }

    /**
     * The source files the layer leaves in place, keyed by relative path.
     *
     * @param  array<mixed>  $layers
     * @return array<string, SplFileInfo>
     */
    private function remaining(string $root, array $layers, string $layer): array
    {
        $remaining = [];
        $covered = [...self::GENERATED, ...$this->strings(data_get($layers, "{$layer}.delete")), ...$this->strings(data_get($layers, 'self.delete'))];

        foreach (self::ROOTS as $directory) {
            if (! is_dir("{$root}/{$directory}")) {
                continue;
            }

            foreach (File::allFiles("{$root}/{$directory}") as $file) {
                $path = "{$directory}/".str_replace('\\', '/', $file->getRelativePathname());

                if (! array_any($covered, static fn (string $prefix): bool => $path === $prefix || str_starts_with($path, $prefix.'/'))) {
                    $remaining[$path] = $file;
                }
            }
        }

        return $remaining;
    }

    /**
     * @return list<string>
     */
    private function strings(mixed $value): array
    {
        return is_array($value) ? array_values(array_filter($value, is_string(...))) : [];
    }
}
