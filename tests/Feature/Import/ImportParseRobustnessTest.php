<?php

declare(strict_types=1);

use App\Contracts\FileScanner;
use App\Imports\ImportRegistry;
use App\Imports\ImportRunner;
use App\Jobs\ParseImportBatch;
use App\Models\ImportRow;
use App\Models\Organization;
use App\Models\TempUpload;
use App\Models\User;
use App\Support\Spreadsheets\SpreadsheetWriter;
use Illuminate\Queue\Attributes\MaxExceptions;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    Notification::fake();
    Storage::fake('temp-uploads');
});

function robustXlsx(array $rows): string
{
    $file = resolve(SpreadsheetWriter::class)->write($rows);
    $bytes = (string) file_get_contents($file);
    File::delete($file);

    return $bytes;
}

function rewriteZip(string $bytes, callable $change): string
{
    $path = sys_get_temp_dir().'/robust-'.uniqid().'.zip';
    file_put_contents($path, $bytes);

    $zip = new ZipArchive;
    $zip->open($path);
    $change($zip);
    $zip->close();

    $result = (string) file_get_contents($path);
    File::delete($path);

    return $result;
}

it('ImportParse ends imported when the job runs before the scan, then again after it', function (): void {
    $organization = Organization::factory()->create();
    $owner = User::factory()->forOrganization($organization)->create();

    $batch = uploadedImport($owner, $organization, "email,role\ngood@example.com,Member\n", 'unscanned');

    $job = new ParseImportBatch($batch->id, $organization->id, $owner->id);

    expect($job->retryUntil()->isFuture())->toBeTrue()
        ->and(new ReflectionClass($job)->getAttributes(MaxExceptions::class)[0]->newInstance()->maxExceptions)->toBe(1);

    $job->withFakeQueueInteractions();
    $job->handle(resolve(ImportRegistry::class), resolve(ImportRunner::class));
    $job->assertReleased();

    TempUpload::withoutOrganizationScope()->whereKey($batch->temp_upload_id)->update(['scanned_at' => now(), 'scan_result' => FileScanner::CLEAN]);

    $job->handle(resolve(ImportRegistry::class), resolve(ImportRunner::class));

    expect($batch->fresh()->status)->toBe('complete')
        ->and($batch->rows()->where('status', ImportRow::IMPORTED)->count())->toBe(1);
});

it('ImportParse turns broken xml partway through a sheet into an unreadable batch', function (): void {
    $organization = Organization::factory()->create();
    $owner = User::factory()->forOrganization($organization)->create();

    $rows = [['email', 'role']];

    foreach (range(1, 300) as $number) {
        $rows[] = ["person{$number}@example.com", 'Member'];
    }

    $bytes = rewriteZip(robustXlsx($rows), function (ZipArchive $zip): void {
        $sheet = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->addFromString('xl/worksheets/sheet1.xml', mb_substr($sheet, 0, (int) (mb_strlen($sheet) * 0.7)));
    });

    $batch = uploadedImport($owner, $organization, $bytes);

    runImport($batch, $owner);

    expect($batch->fresh()->status)->toBe('unreadable')
        ->and($batch->rows()->count())->toBe(0);
});

it('ImportParse starts a second attempt from a clean slate', function (): void {
    $organization = Organization::factory()->create();
    $owner = User::factory()->forOrganization($organization)->create();

    $batch = uploadedImport($owner, $organization, "email,role\ngood@example.com,Member\n");
    $batch->rows()->create(['line_number' => 2, 'data' => ['email' => 'good@example.com', 'role' => 'Member'], 'status' => ImportRow::PENDING]);

    runImport($batch, $owner);

    expect($batch->rows()->count())->toBe(1);
});

it('ImportParse counts the real bytes of a sheet, not the size it declares', function (): void {
    $organization = Organization::factory()->create();
    $owner = User::factory()->forOrganization($organization)->create();

    $bytes = rewriteZip(robustXlsx([['email', 'role']]), function (ZipArchive $zip): void {
        $zip->addFromString('padding.bin', str_repeat('0', 3 * 1024 * 1024));
    });

    // Forge the declared size of every entry in the central directory to 1 byte.
    $offset = 0;

    while (($offset = mb_strpos($bytes, "PK\x01\x02", $offset, '8bit')) !== false) {
        $bytes = substr_replace($bytes, pack('V', 1), $offset + 24, 4);
        $offset += 4;
    }

    config()->set('uploads.max_expanded_mb', 1);

    $batch = uploadedImport($owner, $organization, $bytes);

    runImport($batch, $owner);

    expect($batch->fresh()->status)->toBe('unreadable');
});

it('ImportParse refuses a file with more rows than the cap', function (string $kind): void {
    $organization = Organization::factory()->create();
    $owner = User::factory()->forOrganization($organization)->create();

    config()->set('uploads.max_rows', 2);

    $content = $kind === 'csv'
        ? "email,role\na@example.com,Member\nb@example.com,Member\nc@example.com,Member\n"
        : robustXlsx([['email', 'role'], ['a@example.com', 'Member'], ['b@example.com', 'Member'], ['c@example.com', 'Member']]);

    $batch = uploadedImport($owner, $organization, $content);

    runImport($batch, $owner);

    expect($batch->fresh()->status)->toBe('unreadable')
        ->and($batch->rows()->count())->toBe(0);
})->with(['csv', 'xlsx']);
