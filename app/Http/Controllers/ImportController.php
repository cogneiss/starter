<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Imports\ImportRegistry;
use App\Jobs\ParseImportBatch;
use App\Jobs\ScanTempUpload;
use App\Models\ImportBatch;
use App\Models\ImportRow;
use App\Models\TempUpload;
use App\Models\User;
use App\Support\OrganizationContext;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Uploading a file and reading what became of it.
 *
 * Nothing here opens the file. The request stores the bytes, records an upload
 * nobody trusts yet, and hands both to the queue — a request that parsed a
 * hundred thousand lines would time out, and a request that read a file before
 * the scanner had seen it would make the scanner pointless.
 *
 * Every route resolves its record through a scoped query, so an id from another
 * organization, or from a colleague, is not found rather than refused.
 */
final readonly class ImportController
{
    /** Failed lines sent to the page; the full count travels separately. */
    private const int FAILURES_SHOWN = 200;

    public function create(string $import, ImportRegistry $imports): Response
    {
        Gate::authorize('imports.run');

        return Inertia::render('import/create', [
            'import' => $imports->get($import)->key(),
            'columns' => $imports->get($import)->columns(),
        ]);
    }

    public function store(
        Request $request,
        string $import,
        ImportRegistry $imports,
        OrganizationContext $context,
        #[CurrentUser] User $user,
    ): RedirectResponse {
        Gate::authorize('imports.run');

        $key = $imports->get($import)->key();

        $request->validate([
            'file' => [
                'required',
                'file',
                'extensions:csv,txt,xlsx',
                'mimetypes:text/plain,text/csv,application/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/zip',
                'max:'.config()->integer('uploads.max_kb'),
            ],
        ]);

        $file = $request->file('file');
        assert($file instanceof UploadedFile);

        $disk = config()->string('uploads.disk');

        $upload = TempUpload::query()->create([
            'user_id' => $user->id,
            'disk' => $disk,
            'path' => (string) $file->store('imports', $disk),
            'original_name' => $file->getClientOriginalName(),
            'mime' => $file->getClientMimeType(),
            'size' => $file->getSize(),
            'expires_at' => now()->addHours(config()->integer('uploads.ttl_hours')),
        ]);

        $batch = ImportBatch::query()->create([
            'user_id' => $user->id,
            'temp_upload_id' => $upload->id,
            'import' => $key,
        ]);

        $organizationId = (string) $context->id();

        dispatch(new ScanTempUpload($upload->id, $organizationId));
        dispatch(new ParseImportBatch($batch->id, $organizationId, $user->id));

        return to_route('import.show', $batch->id);
    }

    public function show(Request $request, string $batch): Response
    {
        $record = ImportBatch::ownedBy($request->user())->findOrFail($batch);

        Gate::authorize('view', $record);

        $count = fn (string $status): int => $record->rows()->where('status', $status)->count();

        $imported = $count(ImportRow::IMPORTED);
        $failed = $count(ImportRow::FAILED);
        $pending = $count(ImportRow::PENDING);

        return Inertia::render('import/show', [
            'batch' => [
                'id' => $record->id,
                'import' => $record->import,
                'status' => $record->status,
                'total' => $imported + $failed + $pending,
                'imported' => $imported,
                'failed' => $failed,
                'pending' => $pending,
            ],
            'failures' => $record->rows()
                ->where('status', ImportRow::FAILED)
                ->orderBy('line_number')
                ->limit(self::FAILURES_SHOWN)
                ->get()
                ->map(fn (ImportRow $row): array => [
                    'line_number' => $row->line_number,
                    'data' => $row->data,
                    'errors' => $row->errors ?? [],
                ])
                ->all(),
        ]);
    }
}
