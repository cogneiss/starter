<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Imports\ImportRegistry;
use App\Models\ImportBatch;
use App\Models\ImportRow;
use App\Support\Spreadsheets\SpreadsheetWriter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * The failed lines as a spreadsheet, the reason beside each.
 *
 * The import's own columns come first and in order, so the corrected file
 * uploads as it is: the parser maps by position and ignores the extra cells.
 * It is built from the stored rows alone, because the upload may be pruned.
 */
final readonly class ImportErrorReportController
{
    public function __invoke(
        Request $request,
        string $batch,
        ImportRegistry $imports,
        SpreadsheetWriter $writer,
    ): BinaryFileResponse {
        $record = ImportBatch::ownedBy($request->user())->findOrFail($batch);

        Gate::authorize('view', $record);

        $failed = $record->rows()->where('status', ImportRow::FAILED);

        abort_unless($failed->exists(), 404);

        $columns = $imports->get($record->import)->columns();

        $lines = $failed->orderBy('line_number')->lazy(500)->map(fn (ImportRow $row): array => [
            ...array_map(fn (string $column): string => ($row->data[$column] ?? ''), $columns),
            (string) $row->line_number,
            implode(' ', $row->errors ?? []),
        ]);

        $path = $writer->write(
            collect([[...$columns, __('ui.imports.line'), __('ui.imports.errors')]])->lazy()->concat($lines),
        );

        return response()->download($path, $record->import.'-errors.xlsx')->deleteFileAfterSend();
    }
}
