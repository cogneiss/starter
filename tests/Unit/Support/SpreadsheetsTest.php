<?php

declare(strict_types=1);

use App\Exceptions\UnreadableSpreadsheet;
use App\Support\Spreadsheets\SpreadsheetRows;
use App\Support\Spreadsheets\SpreadsheetWriter;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use OpenSpout\Common\Entity\Cell\BooleanCell;
use OpenSpout\Common\Entity\Cell\DateTimeCell;
use OpenSpout\Common\Entity\Cell\EmptyCell;
use OpenSpout\Common\Entity\Cell\FormulaCell;
use OpenSpout\Common\Entity\Cell\NumericCell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;

beforeEach(function (): void {
    Storage::fake('temp-uploads');
});

function storedSpreadsheet(string $bytes, string $name = 'sheet.bin'): string
{
    Storage::disk('temp-uploads')->put($name, $bytes);

    return $name;
}

function spreadsheetRows(string $path): array
{
    return iterator_to_array(resolve(SpreadsheetRows::class)->read('temp-uploads', $path));
}

function leftoverImportFiles(): array
{
    return glob(sys_get_temp_dir().'/import-*') ?: [];
}

it('Spreadsheets reads a csv by its content, whatever its name', function (): void {
    $path = storedSpreadsheet("email,role\n\"a,b@example.com\",Member\n\nlast@example.com,Admin\n", 'x.xlsx');

    expect(spreadsheetRows($path))->toBe([
        1 => ['email', 'role'],
        2 => ['a,b@example.com', 'Member'],
        3 => [''],
        4 => ['last@example.com', 'Admin'],
    ]);
});

it('Spreadsheets reads an xlsx by its content, with the Excel line numbers', function (): void {
    $file = resolve(SpreadsheetWriter::class)->write([['email', 'role'], ['a@example.com', 'Member'], ['', ''], ['b@example.com', 'Admin']]);
    $path = storedSpreadsheet((string) file_get_contents($file), 'x.csv');
    File::delete($file);

    expect(spreadsheetRows($path))->toBe([
        1 => ['email', 'role'],
        2 => ['a@example.com', 'Member'],
        4 => ['b@example.com', 'Admin'],
    ])->and(leftoverImportFiles())->toBe([]);
});

it('Spreadsheets turns every cell kind into text', function (): void {
    $file = tempnam(sys_get_temp_dir(), 'fixture-');
    $writer = new Writer;
    $writer->openToFile($file);
    $writer->addRow(new Row([
        new FormulaCell('=1+1', 2),
        new DateTimeCell(new DateTimeImmutable('2026-12-26'), (new Style)->withFormat('yyyy-mm-dd')),
        new DateTimeCell(new DateTimeImmutable('2026-12-26 13:45:10'), (new Style)->withFormat('yyyy-mm-dd hh:mm:ss')),
        new BooleanCell(true),
        new BooleanCell(false),
        new EmptyCell(null),
        new NumericCell(42),
        new StringCell('text'),
    ]));
    $writer->addRow(new Row([new StringCell('a'), new EmptyCell(null), new StringCell('c')]));
    $writer->close();

    $path = storedSpreadsheet((string) file_get_contents($file));
    File::delete($file);

    $rows = spreadsheetRows($path);

    expect($rows[1])->toBe(['2', '2026-12-26', '2026-12-26 13:45:10', '1', '0', '', '42', 'text'])
        ->and(array_slice($rows[2], 0, 3))->toBe(['a', '', 'c']);
});

it('Spreadsheets writes a value starting with an equals sign as text, never a formula', function (): void {
    $file = resolve(SpreadsheetWriter::class)->write([['=1+1', '@SUM(1)']]);

    $zip = new ZipArchive;
    $zip->open($file);

    $sheet = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
    $zip->close();
    File::delete($file);

    expect($sheet)->not->toContain('<f>')
        ->and($sheet)->toContain('=1+1');
});

it('Spreadsheets removes its file and rethrows when writing fails', function (): void {
    $before = glob(sys_get_temp_dir().'/export-*') ?: [];

    expect(fn () => resolve(SpreadsheetWriter::class)->write((function (): Generator {
        yield ['fine'];

        throw new RuntimeException('boom');
    })()))->toThrow(RuntimeException::class, 'boom');

    expect(glob(sys_get_temp_dir().'/export-*') ?: [])->toBe($before);
});

it('Spreadsheets rejects a corrupt file that only looks like xlsx', function (): void {
    $path = storedSpreadsheet("PK\x03\x04not really a zip");

    expect(fn (): array => spreadsheetRows($path))->toThrow(UnreadableSpreadsheet::class)
        ->and(leftoverImportFiles())->toBe([]);
});

it('Spreadsheets rejects an xlsx that expands past the limit', function (): void {
    $file = resolve(SpreadsheetWriter::class)->write([['email'], ['a@example.com']]);
    $path = storedSpreadsheet((string) file_get_contents($file));
    File::delete($file);

    config()->set('uploads.max_expanded_mb', 0);

    expect(fn (): array => spreadsheetRows($path))->toThrow(UnreadableSpreadsheet::class)
        ->and(leftoverImportFiles())->toBe([]);
});

it('Spreadsheets wraps a reader failure on a valid zip that is no workbook', function (): void {
    $zip = tempnam(sys_get_temp_dir(), 'fixture-');
    $archive = new ZipArchive;
    $archive->open($zip, ZipArchive::OVERWRITE);
    $archive->addFromString('hello.txt', 'hi');
    $archive->close();

    $path = storedSpreadsheet((string) file_get_contents($zip));
    File::delete($zip);

    expect(fn (): array => spreadsheetRows($path))->toThrow(UnreadableSpreadsheet::class)
        ->and(leftoverImportFiles())->toBe([]);
});

it('Spreadsheets skips an archive entry it cannot stream and still rejects the file', function (): void {
    $zip = tempnam(sys_get_temp_dir(), 'fixture-');
    $archive = new ZipArchive;
    $archive->open($zip, ZipArchive::OVERWRITE);
    $archive->addFromString('secret.xml', 'hidden');
    $archive->setEncryptionName('secret.xml', ZipArchive::EM_AES_256, 'swordfish');
    $archive->close();

    $path = storedSpreadsheet((string) file_get_contents($zip));
    File::delete($zip);

    expect(fn (): array => spreadsheetRows($path))->toThrow(UnreadableSpreadsheet::class)
        ->and(leftoverImportFiles())->toBe([]);
});
