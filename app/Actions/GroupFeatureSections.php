<?php

declare(strict_types=1);

namespace App\Actions;

use App\Support\Site\FeatureSection;
use Illuminate\Support\Collection;

final readonly class GroupFeatureSections
{
    /**
     * @param  Collection<int, FeatureSection>  $sections
     * @return list<array{title: string, items: list<array{slug: string, title: string, summary: string, features: list<array{name: string, anchor: string}>}>}>
     */
    public function handle(Collection $sections): array
    {
        $groups = [];

        foreach ($sections as $section) {
            $groups[$section->group] ??= ['title' => $section->group, 'items' => []];
            $groups[$section->group]['items'][] = [
                'slug' => $section->slug,
                'title' => $section->title,
                'summary' => $section->summary,
                'features' => $section->features,
            ];
        }

        return array_values($groups);
    }
}
