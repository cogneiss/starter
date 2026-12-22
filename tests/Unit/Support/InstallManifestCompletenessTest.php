<?php

declare(strict_types=1);

use App\Support\Install\ManifestCompleteness;
use Illuminate\Support\Facades\File;

it('every prunable layer declares its symbols', function (): void {
    expect(config()->array('install.layers.billing.symbols'))
        ->toContain('App\Billing', 'Laravel\Cashier', 'CurrentPlan', 'organization-billing', 'StripeWebhookController')
        ->and(config()->array('install.layers.ai.symbols'))
        ->toContain('App\Ai', 'App\Mcp', 'Laravel\Ai', 'GrantAiCredits');
});

it('the billing layer covers every file that names its symbols', function (): void {
    expect(new ManifestCompleteness()->uncovered(base_path(), config()->array('install.layers'), 'billing'))->toBe([]);
});

it('the ai layer covers every file that names its symbols', function (): void {
    expect(new ManifestCompleteness()->uncovered(base_path(), config()->array('install.layers'), 'ai'))->toBe([]);
});

it('an unlisted file that names a layer symbol is reported', function (): void {
    $root = sys_get_temp_dir().'/install-completeness-'.uniqid();

    File::ensureDirectoryExists($root.'/app/Layer');
    File::ensureDirectoryExists($root.'/resources/js/routes');
    File::put($root.'/app/Layer/Deleted.php', 'use App\Layer\Thing;');
    File::put($root.'/app/Edited.php', 'use App\Layer\Thing;');
    File::put($root.'/app/Forgotten.php', 'use App\Layer\Thing;');
    File::put($root.'/app/Other.php', 'use App\Elsewhere;');
    File::put($root.'/app/Self.php', 'use App\Layer\Thing;');
    File::put($root.'/resources/js/routes/generated.ts', 'App\Layer');

    $uncovered = new ManifestCompleteness()->uncovered($root, [
        'layer' => ['symbols' => ['App\Layer'], 'delete' => ['app/Layer'], 'edit' => ['app/Edited.php' => [['x']]]],
        'self' => ['delete' => ['app/Self.php']],
    ], 'layer');

    File::deleteDirectory($root);

    expect($uncovered)->toBe(['app/Forgotten.php']);
});

it('the self layer removes the kit docs and manifest tests', function (): void {
    expect(config()->array('install.layers.self.delete'))->toContain(
        'tests/Feature/FeaturesPathsTest.php',
        'tests/Feature/FeaturesCoverageTest.php',
        'tests/Feature/FeaturesPageTest.php',
        'tests/Feature/AgentDocPathsTest.php',
        'tests/Feature/Docs',
        'tests/Unit/Support/InstallManifestCompletenessTest.php',
    );
});
