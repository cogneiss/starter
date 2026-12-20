<?php

declare(strict_types=1);

use Symfony\Component\Finder\Finder;

/**
 * Hypothetical or placeholder references, keyed by doc, each with the reason it is allowed.
 *
 * @var array<string, array<string, string>>
 */
const AGENT_DOC_ALLOWED = [
    '.ai/skills/resource-spine/SKILL.md' => [
        'app/Models/Project.php' => 'worked example: Project is a hypothetical model',
        'database/factories/ProjectFactory.php' => 'worked example: Project is a hypothetical model',
        'app/Data/ProjectData.php' => 'worked example: Project is a hypothetical model',
        'app/Policies/ProjectPolicy.php' => 'worked example: Project is a hypothetical model',
        'app/Actions/CreateProject.php' => 'worked example: Project is a hypothetical model',
        'app/Http/Requests/StoreProjectRequest.php' => 'worked example: Project is a hypothetical model',
        'app/Resources/Definitions/ProjectResource.php' => 'worked example: Project is a hypothetical model',
    ],
];

it('Agent skills and rules cite only paths, commands and scripts that exist', function (): void {
    $problems = [];

    foreach (Finder::create()->files()->in([base_path('.ai/rules'), base_path('.ai/skills')])->name('*.md')->sortByName() as $file) {
        $relative = str_replace(base_path().'/', '', $file->getPathname());
        $allowed = array_keys(AGENT_DOC_ALLOWED[$relative] ?? []);

        array_push($problems, ...docReferenceProblems($file->getPathname(), $allowed));
    }

    expect($problems)->toBe([]);
});
