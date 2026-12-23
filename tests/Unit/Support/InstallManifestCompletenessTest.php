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
    File::ensureDirectoryExists($root.'/bootstrap/ssr/assets');
    File::put($root.'/bootstrap/ssr/assets/page.js.map', 'App\Layer');

    $uncovered = new ManifestCompleteness()->uncovered($root, [
        'layer' => ['symbols' => ['App\Layer'], 'delete' => ['app/Layer'], 'edit' => ['app/Edited.php' => [['use App\Layer\Thing;']]]],
        'self' => ['delete' => ['app/Self.php']],
    ], 'layer');

    File::deleteDirectory($root);

    expect($uncovered)->toBe(['app/Forgotten.php']);
});

it('a file the layer cuts is still reported for what the cuts leave', function (string $path, string $contents, string $symbol): void {
    $root = sys_get_temp_dir().'/install-completeness-'.uniqid();

    File::ensureDirectoryExists(dirname($root.'/'.$path));
    File::put($root.'/'.$path, "cut me\n".$contents);

    $uncovered = new ManifestCompleteness()->uncovered($root, [
        'layer' => ['symbols' => [$symbol], 'edit' => [$path => [["cut me\n"]]]],
    ], 'layer');

    File::deleteDirectory($root);

    expect($uncovered)->toBe([$path]);
})->with([
    'a class reference beside a cut' => ['app/Edited.php', 'use App\Ai\Thing;', 'App\Ai'],
]);

it('a blind spot is reported', function (string $layer, string $path, string $contents): void {
    $root = sys_get_temp_dir().'/install-completeness-'.uniqid();

    File::ensureDirectoryExists(dirname($root.'/'.$path));
    File::put($root.'/'.$path, $contents);

    $uncovered = new ManifestCompleteness()->uncovered($root, [
        $layer => ['symbols' => config()->array("install.layers.{$layer}.symbols")],
    ], $layer);

    File::deleteDirectory($root);

    expect($uncovered)->toBe([$path]);
})->with([
    'a migration on an AI table' => ['ai', 'database/migrations/2027_01_01_000000_alter.php', "Schema::table('ai_documents', fn () => null);"],
    'a migration on the credit ledger' => ['ai', 'database/migrations/2027_01_01_000001_alter.php', "Schema::table('ai_credit_ledger', fn () => null);"],
    'a page importing an AI proposal route' => ['ai', 'resources/js/pages/a.tsx', "import { index } from '@/routes/ai-proposal';"],
    'a page importing the assistant route' => ['ai', 'resources/js/pages/b.tsx', "import { index } from '@/routes/assistant';"],
    'an action using the checkout action' => ['billing', 'app/Actions/A.php', 'public function __construct(StartBillingCheckout $checkout) {}'],
    'an action using the portal action' => ['billing', 'app/Actions/B.php', 'public function __construct(OpenBillingPortal $portal) {}'],
]);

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
