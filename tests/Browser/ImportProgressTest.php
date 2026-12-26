<?php

declare(strict_types=1);

use App\Enums\OrganizationExportStatus;
use App\Models\ImportBatch;
use App\Models\ImportRow;
use App\Models\Organization;
use App\Models\OrganizationExport;
use App\Models\User;

it('moves a pending import to its result without a reload', function (): void {
    $organization = Organization::factory()->create();
    $owner = User::factory()->forOrganization($organization)->create();
    $this->actingAs($owner);

    $batch = ImportBatch::factory()->create(['organization_id' => $organization->id, 'user_id' => $owner->id]);
    $batch->rows()->create([
        'line_number' => 2,
        'data' => [],
        'status' => ImportRow::FAILED,
        'errors' => ['Bad email.'],
    ]);

    $page = visit(route('import.show', $batch->id, false))
        ->wait(1)
        ->assertPresent('[data-test="import-progress"]')
        ->assertDontSee('Retry failed lines')
        ->assertNoAccessibilityIssues(level: 3);

    $batch->forceFill(['status' => 'complete'])->save();

    $page->waitForText('Retry failed lines')
        ->assertSee('Finished')
        ->assertNoConsoleLogs()
        ->assertNoJavaScriptErrors();
});

it('moves an export from building to ready without a reload', function (): void {
    $organization = Organization::factory()->create();
    $owner = User::factory()->forOrganization($organization)->create();
    $this->actingAs($owner);

    $export = OrganizationExport::factory()->create([
        'organization_id' => $organization->id,
        'status' => OrganizationExportStatus::Building,
    ]);

    $page = visit('/settings/organization/exports')->wait(1)->assertSee('Building');

    $export->forceFill(['status' => OrganizationExportStatus::Ready])->save();

    $page->waitForText('Ready')->assertNoConsoleLogs();
});
