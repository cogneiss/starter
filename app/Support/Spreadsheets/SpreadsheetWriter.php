<?php

declare(strict_types=1);

namespace App\Support\Spreadsheets;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Throwable;

/**
 * Writes rows of text to an xlsx file in a temporary location.
 *
 * Every value is written as plain text. A string that starts with `=` would
 * otherwise become a live formula, and these values came from people.
 */
final readonly class SpreadsheetWriter
{
    /**
     * @param  iterable<list<string>>  $rows
     * @return string path of the file; the caller removes it
     */
    public function write(iterable $rows): string
    {
        $path = sys_get_temp_dir().'/export-'.Str::random(32).'.xlsx';

        try {
            $writer = new Writer;
            $writer->openToFile($path);

            foreach ($rows as $row) {
                $writer->addRow(Row::fromValues($row, detectFormulas: false));
            }

            $writer->close();
        } catch (Throwable $throwable) {
            if (file_exists($path)) {
                File::delete($path);
            }

            throw $throwable;
        }

        return $path;
    }
}
