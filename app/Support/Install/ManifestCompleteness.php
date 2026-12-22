<?php

declare(strict_types=1);

namespace App\Support\Install;

use Illuminate\Support\Facades\File;

/**
 * Finds the files a layer of `config/install.php` forgot: those naming one of
 * its `symbols` while the layer neither deletes nor edits them. What the `self`
 * layer deletes counts as covered, since it never outlives the install. The
 * match is a case-sensitive fixed string, as `rg -F` would do it.
 */
final readonly class ManifestCompleteness
{
    private const array ROOTS = ['app', 'bootstrap', 'config', 'routes', 'resources/js', 'database', 'tests'];

    /** Git-ignored output that is rebuilt from the sources above. */
    private const array GENERATED = ['bootstrap/cache', 'resources/js/actions', 'resources/js/routes', 'resources/js/wayfinder'];

    /**
     * @param  array<mixed>  $layers  The `install.layers` manifest.
     * @return list<string>
     */
    public function uncovered(string $root, array $layers, string $layer): array
    {
        $symbols = $this->strings(data_get($layers, "{$layer}.symbols"));
        $edits = data_get($layers, "{$layer}.edit");
        $edited = is_array($edits) ? array_keys($edits) : [];
        $covered = [...self::GENERATED, ...$this->strings(data_get($layers, "{$layer}.delete")), ...$this->strings(data_get($layers, 'self.delete'))];
        $uncovered = [];

        foreach (self::ROOTS as $directory) {
            if (! is_dir("{$root}/{$directory}")) {
                continue;
            }

            foreach (File::allFiles("{$root}/{$directory}") as $file) {
                $path = "{$directory}/".str_replace('\\', '/', $file->getRelativePathname());

                if (in_array($path, $edited, true)) {
                    continue;
                }

                if (array_any($covered, static fn (string $prefix): bool => $path === $prefix || str_starts_with($path, $prefix.'/'))) {
                    continue;
                }

                $contents = $file->getContents();

                if (array_any($symbols, static fn (string $symbol): bool => str_contains($contents, $symbol))) {
                    $uncovered[] = $path;
                }
            }
        }

        sort($uncovered);

        return $uncovered;
    }

    /**
     * @return list<string>
     */
    private function strings(mixed $value): array
    {
        return is_array($value) ? array_values(array_filter($value, is_string(...))) : [];
    }
}
