<?php

declare(strict_types=1);

namespace App\Actions;

use Illuminate\Support\Str;

final readonly class ExtractNamedFeatures
{
    /**
     * The named features of one section: the first-column cell of each table
     * row and the bold term that opens a bullet or numbered item. Fenced code
     * is skipped. Anchors are unique within the section.
     *
     * @return list<array{name: string, anchor: string}>
     */
    public function handle(string $body): array
    {
        $features = [];
        $used = [];
        $inFence = false;
        $inTable = false;

        foreach (explode("\n", str_replace("\r", '', $body)) as $line) {
            $inFence = preg_match('/^\s*(```|~~~)/', $line) === 1 ? ! $inFence : $inFence;
            $name = $inFence ? null : $this->name($line, $inTable);
            $inTable = ! $inFence && str_starts_with(mb_ltrim($line), '|');
            $base = Str::slug((string) $name);

            if ($base === '') {
                continue;
            }

            $anchor = $base;

            for ($copy = 2; isset($used[$anchor]); $copy++) {
                $anchor = "{$base}-{$copy}";
            }

            $used[$anchor] = true;
            $features[] = ['name' => (string) $name, 'anchor' => $anchor];
        }

        return $features;
    }

    private function name(string $line, bool $inTable): ?string
    {
        if (str_starts_with(mb_ltrim($line), '|')) {
            $cell = mb_trim(explode('|', mb_ltrim($line), 3)[1]);

            return ! $inTable || preg_match('/^[\s:-]*$/', $cell) === 1 ? null : $this->plain($cell);
        }

        return preg_match('/^\s*(?:[-*+]|\d+\.)\s+\*\*(.+?)\*\*/', $line, $found) === 1 ? $this->plain($found[1]) : null;
    }

    private function plain(string $markdown): string
    {
        $text = preg_replace('/!?\[([^\]]*)\]\([^)]*\)/', '$1', $markdown) ?? $markdown;

        return mb_trim(str_replace(['`', '**', '__', '*'], '', $text));
    }
}
