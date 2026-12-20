<?php

declare(strict_types=1);

namespace App\Actions;

use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

final readonly class ParseFrontMatter
{
    /**
     * Split a markdown file into its front matter and body. A file with no
     * front matter, malformed YAML or YAML that is not a map gives null, so a
     * bad file is skipped instead of breaking the page that lists it.
     *
     * @return array{0: array<string, mixed>, 1: string}|null
     */
    public function handle(string $contents): ?array
    {
        if (preg_match('/\A---\R(.*?)\R---\R?(.*)\z/s', $contents, $parts) !== 1) {
            return null;
        }

        try {
            $meta = Yaml::parse($parts[1], Yaml::PARSE_DATETIME);
        } catch (ParseException) {
            return null;
        }

        if (! is_array($meta)) {
            return null;
        }

        /** @var array<string, mixed> $meta */
        return [$meta, mb_trim($parts[2])];
    }
}
