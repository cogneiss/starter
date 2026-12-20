<?php

declare(strict_types=1);

use App\Enums\OrganizationExportStatus;
use App\Models\OrganizationExport;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    Storage::fake('local');
});

it('expires lapsed exports in every organization and deletes their files', function (): void {
    Storage::disk('local')->put('organization-exports/a.zip', 'zip');
    Storage::disk('local')->put('organization-exports/b.zip', 'zip');
    Storage::disk('local')->put('organization-exports/c.zip', 'zip');

    $a = OrganizationExport::factory()->expired()->create(['path' => 'organization-exports/a.zip']);
    $b = OrganizationExport::factory()->expired()->create(['path' => 'organization-exports/b.zip']);
    $live = OrganizationExport::factory()->ready()->create(['path' => 'organization-exports/c.zip']);

    $this->artisan('organizations:prune-exports')->assertSuccessful();

    Storage::disk('local')->assertMissing('organization-exports/a.zip');
    Storage::disk('local')->assertMissing('organization-exports/b.zip');
    Storage::disk('local')->assertExists('organization-exports/c.zip');

    expect(OrganizationExport::withoutOrganizationScope()->findOrFail($a->id)->status)->toBe(OrganizationExportStatus::Expired)
        ->and(OrganizationExport::withoutOrganizationScope()->findOrFail($a->id)->path)->toBeNull()
        ->and(OrganizationExport::withoutOrganizationScope()->findOrFail($b->id)->status)->toBe(OrganizationExportStatus::Expired)
        ->and(OrganizationExport::withoutOrganizationScope()->findOrFail($live->id)->status)->toBe(OrganizationExportStatus::Ready);
});
