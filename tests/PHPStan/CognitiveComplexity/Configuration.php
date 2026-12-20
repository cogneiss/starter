<?php

declare(strict_types=1);

namespace Tests\PHPStan\CognitiveComplexity;

use InvalidArgumentException;

final readonly class Configuration
{
    /**
     * @param  list<array{path: string, function?: int, class?: int}>  $paths
     */
    public function __construct(
        private int $functionLimit,
        private int $classLimit,
        private array $paths = [],
        private string $root = '',
    ) {
        foreach ($paths as $entry) {
            if (str_starts_with($entry['path'], '*')) {
                throw new InvalidArgumentException(sprintf('cognitive_complexity.paths: "%s" starts with "*", which would also match app/. Anchor it, e.g. "tests/*".', $entry['path']));
            }
        }
    }

    /**
     * @param  array{function: int, class: int, paths: list<array{path: string, function?: int, class?: int}>}  $parameters
     */
    public static function fromParameters(array $parameters, string $root): self
    {
        return new self($parameters['function'], $parameters['class'], $parameters['paths'], $root);
    }

    public function functionLimit(string $file): int
    {
        return $this->limit($file, 'function', $this->functionLimit);
    }

    public function classLimit(string $file): int
    {
        return $this->limit($file, 'class', $this->classLimit);
    }

    /**
     * The first `paths` entry whose pattern matches the file wins, even when it
     * sets only the other limit; the defaults apply to everything it leaves out.
     * `*` stays inside one directory (FNM_PATHNAME), so `tests/*` is the files directly
     * under `tests`; list a deeper directory as its own entry. A pattern may not
     * start with `*`.
     *
     * @param  'function'|'class'  $key
     */
    private function limit(string $file, string $key, int $default): int
    {
        $relative = $this->relative($file);

        foreach ($this->paths as $entry) {
            if (fnmatch($entry['path'], $relative, FNM_PATHNAME)) {
                return $entry[$key] ?? $default;
            }
        }

        return $default;
    }

    private function relative(string $file): string
    {
        $prefix = mb_rtrim($this->root, '/').'/';

        return $this->root !== '' && str_starts_with($file, $prefix) ? mb_substr($file, mb_strlen($prefix)) : $file;
    }
}
