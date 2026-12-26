<?php

declare(strict_types=1);

use App\Imports\ImportRegistry;
use App\Imports\ImportRunner;
use App\Jobs\ParseImportBatch;
use App\Models\ImportRow;
use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\User;
use App\Support\Spreadsheets\SpreadsheetWriter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    Notification::fake();
    Storage::fake('temp-uploads');
});

function xlsxBytes(array $rows): string
{
    $file = resolve(SpreadsheetWriter::class)->write($rows);
    $bytes = (string) file_get_contents($file);
    File::delete($file);

    return $bytes;
}

it('ImportXlsx imports good rows and reports a bad one with its Excel line number', function (): void {
    $organization = Organization::factory()->create();
    $owner = User::factory()->forOrganization($organization)->create();

    $batch = uploadedImport($owner, $organization, xlsxBytes([
        ['email', 'role'],
        ['good@example.com', 'Member'],
        ['', ''],
        ['not-an-email', 'Member'],
    ]));

    runImport($batch, $owner);

    $rows = $batch->rows()->orderBy('line_number')->get();

    expect($rows)->toHaveCount(2)
        ->and($rows[0]->status)->toBe(ImportRow::IMPORTED)
        ->and($rows[1]->status)->toBe(ImportRow::FAILED)
        ->and($rows[1]->line_number)->toBe(4)
        ->and($batch->fresh()->status)->toBe('complete')
        ->and(OrganizationInvitation::withoutOrganizationScope()->pluck('email')->all())->toBe(['good@example.com']);
});

it('ImportXlsx rejects a corrupt file and stores no rows', function (): void {
    $organization = Organization::factory()->create();
    $owner = User::factory()->forOrganization($organization)->create();

    $batch = uploadedImport($owner, $organization, "PK\x03\x04garbage");

    runImport($batch, $owner);

    expect($batch->fresh()->status)->toBe('unreadable')
        ->and($batch->rows()->count())->toBe(0);
});

it('ImportXlsx removes rows already stored when the file turns out unreadable', function (): void {
    $organization = Organization::factory()->create();
    $owner = User::factory()->forOrganization($organization)->create();

    $rows = [['email', 'role']];

    foreach (range(1, 3) as $number) {
        $rows[] = ["person{$number}@example.com", 'Member'];
    }

    $batch = uploadedImport($owner, $organization, xlsxBytes($rows));
    $batch->rows()->create(['line_number' => 99, 'data' => [], 'status' => ImportRow::PENDING]);

    config()->set('uploads.max_expanded_mb', 0);

    runImport($batch, $owner);

    expect($batch->fresh()->status)->toBe('unreadable')
        ->and($batch->rows()->count())->toBe(0);
});

it('ImportXlsx does not read an unscanned or infected file', function (string $state, string $status): void {
    $organization = Organization::factory()->create();
    $owner = User::factory()->forOrganization($organization)->create();

    $batch = uploadedImport($owner, $organization, xlsxBytes([['email', 'role'], ['a@example.com', 'Member']]), $state);

    $job = new ParseImportBatch($batch->id, $organization->id, $owner->id);
    $job->withFakeQueueInteractions();
    $job->handle(resolve(ImportRegistry::class), resolve(ImportRunner::class));

    expect($batch->rows()->count())->toBe(0)
        ->and($batch->fresh()->status)->toBe($status);
})->with([
    'unscanned' => ['unscanned', 'pending'],
    'infected' => ['infected', 'rejected'],
]);

it('ImportXlsx accepts a real xlsx upload and refuses an exe', function (): void {
    Queue::fake();

    $organization = Organization::factory()->create();
    $owner = User::factory()->forOrganization($organization)->create();
    $url = route('import.store', ['import' => 'organization-invitations']);

    $this->actingAs($owner)
        ->post($url, ['file' => UploadedFile::fake()->createWithContent('members.xlsx', xlsxBytes([['email', 'role']]))])
        ->assertSessionHasNoErrors();

    $this->actingAs($owner)
        ->post($url, ['file' => UploadedFile::fake()->createWithContent('members.exe', "MZ\x90\x00binary")])
        ->assertSessionHasErrors('file');

    $this->assertDatabaseCount('import_batches', 1);
});

it('ImportXlsx refuses an oversize xlsx', function (): void {
    Queue::fake();
    config()->set('uploads.max_kb', 1);

    $organization = Organization::factory()->create();
    $owner = User::factory()->forOrganization($organization)->create();

    $this->actingAs($owner)
        ->post(route('import.store', ['import' => 'organization-invitations']), [
            'file' => UploadedFile::fake()->create('members.xlsx', 2, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'),
        ])
        ->assertSessionHasErrors('file');

    $this->assertDatabaseCount('import_batches', 0);
});
