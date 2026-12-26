<?php

declare(strict_types=1);

namespace App\Support\Spreadsheets;

use App\Exceptions\UnreadableSpreadsheet;
use DateTimeInterface;
use Generator;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\EmptyCell;
use OpenSpout\Common\Entity\Cell\ErrorCell;
use OpenSpout\Common\Entity\Cell\FormulaCell;
use OpenSpout\Common\Exception\OpenSpoutException;
use OpenSpout\Reader\XLSX\Options;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Reader\XLSX\SheetIterator;
use ZipArchive;

/**
 * Reads the rows of an uploaded CSV or xlsx file, one at a time.
 *
 * The format comes from the first bytes, never from the name: the stored name
 * is whatever the framework picked. Both branches stream, so a file of a
 * hundred thousand lines costs the memory of one.
 */
final readonly class SpreadsheetRows
{
    private const string ZIP_MAGIC = "PK\x03\x04";

    /**
     * @return Generator<int, list<string>> rows keyed by their 1-based line number
     *
     * @throws UnreadableSpreadsheet
     */
    public function read(string $disk, string $path): Generator
    {
        $stream = Storage::disk($disk)->readStream($path);
        assert(is_resource($stream));

        $magic = (string) fread($stream, 4);
        rewind($stream);

        return $magic === self::ZIP_MAGIC ? $this->readXlsx($stream) : $this->readCsv($stream);
    }

    /**
     * @param  resource  $stream
     * @return Generator<int, list<string>>
     */
    private function readCsv(mixed $stream): Generator
    {
        $number = 0;

        try {
            while (($values = fgetcsv($stream, escape: '\\')) !== false) {
                $number++;

                yield $number => array_map(fn (?string $value): string => (string) $value, $values);
            }
        } finally {
            fclose($stream);
        }
    }

    /**
     * The file is copied, checked and opened here, before the first row is
     * asked for, so a file that cannot be read fails at once and not half way.
     *
     * @param  resource  $stream
     * @return Generator<int, list<string>>
     *
     * @throws UnreadableSpreadsheet
     */
    private function readXlsx(mixed $stream): Generator
    {
        $temp = sys_get_temp_dir().'/import-'.Str::random(32);
        $reader = new Reader(new Options(SHOULD_PRESERVE_EMPTY_ROWS: true));

        try {
            $target = fopen($temp, 'wb');
            assert(is_resource($target));
            stream_copy_to_stream($stream, $target);
            fclose($target);
            fclose($stream);

            $this->guardExpandedSize($temp);
            $reader->open($temp);
        } catch (OpenSpoutException $exception) {
            $this->discard($reader, $temp);

            throw UnreadableSpreadsheet::corrupt($exception);
        } catch (UnreadableSpreadsheet $exception) {
            $this->discard($reader, $temp);

            throw $exception;
        }

        return $this->sheetRows($reader, $reader->getSheetIterator(), $temp);
    }

    /**
     * @return Generator<int, list<string>>
     */
    private function sheetRows(Reader $reader, SheetIterator $sheets, string $temp): Generator
    {
        try {
            foreach ($sheets as $sheet) {
                $number = 0;

                foreach ($sheet->getRowIterator() as $row) {
                    $number++;

                    $cells = $this->cells($row->cells);

                    if (array_filter($cells, fn (string $cell): bool => $cell !== '') === []) {
                        continue;
                    }

                    yield $number => $cells;
                }

                break;
            }
        } finally {
            $this->discard($reader, $temp);
        }
    }

    private function discard(Reader $reader, string $temp): void
    {
        $reader->close();

        if (file_exists($temp)) {
            File::delete($temp);
        }
    }

    private function guardExpandedSize(string $path): void
    {
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw UnreadableSpreadsheet::corrupt();
        }

        $limit = config()->integer('uploads.max_expanded_mb') * 1024 * 1024;
        $expanded = 0;

        // The declared size is the file's own claim; the bytes actually
        // inflated are what count.
        for ($index = 0; $index < $zip->numFiles; $index++) {
            $entry = $zip->getStreamIndex($index);

            if ($entry === false) {
                continue;
            }

            while (! feof($entry) && $expanded <= $limit) {
                $expanded += mb_strlen((string) fread($entry, 65536), '8bit');
            }

            fclose($entry);

            if ($expanded > $limit) {
                break;
            }
        }

        $zip->close();

        if ($expanded > $limit) {
            throw UnreadableSpreadsheet::tooLarge();
        }
    }

    /**
     * @param  array<int, Cell>  $cells
     * @return list<string>
     */
    private function cells(array $cells): array
    {
        $values = [];
        $last = $cells === [] ? -1 : max(array_keys($cells));

        for ($index = 0; $index <= $last; $index++) {
            $values[] = isset($cells[$index]) ? $this->text($cells[$index]) : '';
        }

        return $values;
    }

    private function text(Cell $cell): string
    {
        $value = match (true) {
            $cell instanceof FormulaCell => $cell->getComputedValue(),
            $cell instanceof ErrorCell, $cell instanceof EmptyCell => null,
            default => $cell->getValue(),
        };

        return match (true) {
            $value instanceof DateTimeInterface => $value->format($value->format('H:i:s') === '00:00:00' ? 'Y-m-d' : 'Y-m-d H:i:s'),
            is_bool($value) => $value ? '1' : '0',
            is_scalar($value) => (string) $value,
            default => '',
        };
    }
}
