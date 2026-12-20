<?php

declare(strict_types=1);

namespace App\Actions;

use App\Data\HelpTopicData;

/**
 * The docs page that explains the screen a route name belongs to: the exact
 * name, or the longest name prefix on a dot boundary, from `site.help_topics`.
 */
final readonly class ResolveHelpTopic
{
    public function handle(?string $routeName): ?HelpTopicData
    {
        if ($routeName === null) {
            return null;
        }

        /** @var array<string, array{section: string, page: string}> $topics */
        $topics = config()->array('site.help_topics');
        $best = null;

        foreach (array_keys($topics) as $name) {
            $matches = $routeName === $name || str_starts_with($routeName, $name.'.');

            if ($matches && ($best === null || mb_strlen($name) > mb_strlen($best))) {
                $best = $name;
            }
        }

        return $best === null
            ? null
            : new HelpTopicData(section: $topics[$best]['section'], page: $topics[$best]['page']);
    }
}
