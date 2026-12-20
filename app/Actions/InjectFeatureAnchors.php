<?php

declare(strict_types=1);

namespace App\Actions;

use Illuminate\Support\Str;

final readonly class InjectFeatureAnchors
{
    /**
     * Adds `id="{anchor}"` to the first cell of each table row and to each list
     * item that opens with bold text, matching the section's named features in
     * document order. The ids come from slugs, so they need no escaping.
     *
     * @param  list<array{name: string, anchor: string}>  $features
     */
    public function handle(string $html, array $features): string
    {
        $next = 0;

        return preg_replace_callback(
            '#<tr>(\s*)<td([^>]*)>(.*?)</td>|<li>(\s*(?:<p>)?<strong>(.*?)</strong>)#s',
            function (array $found) use ($features, &$next): string {
                $isCell = ! isset($found[5]);
                $text = html_entity_decode(strip_tags($isCell ? $found[3] : $found[5]));
                $feature = $features[$next] ?? null;

                if ($feature === null || Str::slug($text) !== Str::slug($feature['name'])) {
                    return $found[0];
                }

                $next++;

                return $isCell
                    ? "<tr>{$found[1]}<td id=\"{$feature['anchor']}\"{$found[2]}>{$found[3]}</td>"
                    : "<li id=\"{$feature['anchor']}\">{$found[4]}</strong>";
            },
            $html,
        ) ?? $html;
    }
}
