<?php

declare(strict_types=1);

use App\Models\ImportBatch;
use App\Models\ImportRow;
use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\User;
use App\Support\OrganizationContext;
use App\Support\Spreadsheets\SpreadsheetWriter;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use OpenSpout\Reader\XLSX\Reader;

beforeEach(function (): void {
    Notification::fake();
    Storage::fake('temp-uploads');
});

/**
 * @return list<list<string>>
 */
function reportRows(string $path): array
{
    $reader = new Reader;
    $reader->open($path);

    $rows = [];

    foreach ($reader->getSheetIterator() as $sheet) {
        foreach ($sheet->getRowIterator() as $row) {
            $rows[] = array_map(strval(...), $row->toArray());
        }
    }

    $reader->close();

    return $rows;
}

function reportPath(TestResponse $response): string
{
    return $response->baseResponse->getFile()->getPathname();
}

function failedBatch(User $owner, Organization $organization): ImportBatch
{
    $batch = uploadedImport($owner, $organization, <<<'CSV'
        email,role
        good@example.com,Member
        =not-an-email,Member
        bad@@example.com,Admin
        CSV);

    runImport($batch, $owner);

    return $batch;
}

it('ImportErrorReport lists only the failed rows, import columns first, then Line and Errors', function (): void {
    $organization = Organization::factory()->create();
    $owner = User::factory()->forOrganization($organization)->create();
    $batch = failedBatch($owner, $organization);

    $response = $this->actingAs($owner)->get(route('import.errors', ['batch' => $batch->id]))->assertOk();

    $rows = reportRows(reportPath($response));
    $failed = $batch->rows()->where('status', ImportRow::FAILED)->orderBy('line_number')->get();

    expect($rows)->toHaveCount(3)
        ->and($rows[0])->toBe(['email', 'role', 'Line', 'Errors'])
        ->and($rows[1][0])->toBe('=not-an-email')
        ->and($rows[1][1])->toBe('Member')
        ->and($rows[1][2])->toBe((string) $failed[0]->line_number)
        ->and($rows[1][3])->toBe(implode(' ', $failed[0]->errors))
        ->and($rows[2][0])->toBe('bad@@example.com')
        ->and($response->headers->get('content-disposition'))->toContain('organization-invitations-errors.xlsx');
});

it('ImportErrorReport removes its temp file once sent', function (): void {
    $organization = Organization::factory()->create();
    $owner = User::factory()->forOrganization($organization)->create();
    $batch = failedBatch($owner, $organization);

    $response = $this->actingAs($owner)->get(route('import.errors', ['batch' => $batch->id]))->assertOk();
    $path = reportPath($response);

    expect(file_exists($path))->toBeTrue();

    ob_start();
    $response->baseResponse->sendContent();
    ob_end_clean();

    expect(file_exists($path))->toBeFalse();
});

it('ImportErrorReport corrected and uploaded again imports the rows', function (): void {
    $organization = Organization::factory()->create();
    $owner = User::factory()->forOrganization($organization)->create();
    $batch = failedBatch($owner, $organization);

    $response = $this->actingAs($owner)->get(route('import.errors', ['batch' => $batch->id]))->assertOk();

    $report = reportRows(reportPath($response));
    $report[1][0] = 'one@example.com';
    $report[2][0] = 'two@example.com';

    $file = resolve(SpreadsheetWriter::class)->write($report);
    $bytes = (string) file_get_contents($file);
    File::delete($file);

    $again = uploadedImport($owner, $organization, $bytes);

    runImport($again, $owner);

    expect($again->rows()->where('status', ImportRow::IMPORTED)->count())->toBe(2)
        ->and(OrganizationInvitation::withoutOrganizationScope()->pluck('email')->sort()->values()->all())
        ->toBe(['good@example.com', 'one@example.com', 'two@example.com']);
});

it("ImportErrorReport is not found for a colleague's batch", function (): void {
    $organization = Organization::factory()->create();
    $owner = User::factory()->forOrganization($organization)->create();
    $colleague = User::factory()->forOrganization($organization)->create();
    $batch = failedBatch($owner, $organization);

    $this->actingAs($colleague)->get(route('import.errors', ['batch' => $batch->id]))->assertNotFound();
});

it('ImportErrorReport is not found for a batch with no failures', function (): void {
    $organization = Organization::factory()->create();
    $owner = User::factory()->forOrganization($organization)->create();

    $clean = uploadedImport($owner, $organization, "email,role\ngood2@example.com,Member\n");
    runImport($clean, $owner);

    $this->actingAs($owner)->get(route('import.errors', ['batch' => $clean->id]))->assertNotFound();
});

it("ImportErrorReport is not found for another organization's batch", function (): void {
    $ours = Organization::factory()->create();
    $owner = User::factory()->forOrganization($ours)->create();

    $theirs = Organization::factory()->create();
    $stranger = User::factory()->forOrganization($theirs)->create();

    $batch = resolve(OrganizationContext::class)->runAs($theirs, fn (): ImportBatch => failedBatch($stranger, $theirs));

    $this->actingAs($owner)->get(route('import.errors', ['batch' => $batch->id]))->assertNotFound();
});
