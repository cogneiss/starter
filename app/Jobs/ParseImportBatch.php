<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Actions\PromoteTempUpload;
use App\Exceptions\UnreadableSpreadsheet;
use App\Imports\ImportContract;
use App\Imports\ImportRegistry;
use App\Imports\ImportRunner;
use App\Models\ImportBatch;
use App\Models\ImportRow;
use App\Models\Organization;
use App\Models\TempUpload;
use App\Models\User;
use App\Support\OrganizationContext;
use App\Support\RowSecurity;
use App\Support\Spreadsheets\SpreadsheetRows;
use DateTimeInterface;
use ErrorException;
use Generator;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\MaxExceptions;
use Illuminate\Support\LazyCollection;
use OpenSpout\Common\Exception\OpenSpoutException;
use Throwable;

/**
 * Reads one uploaded file and imports what is in it.
 *
 * The file is never read in a request and never held in memory: it is streamed
 * a line at a time into `import_rows` in chunks, and the rows are then executed
 * in chunks of their own, so a file of a hundred thousand lines costs the same
 * memory as a file of ten.
 *
 * A worker keeps its container between jobs, so the organization the last batch
 * bound is still bound when this one starts. Everything below runs inside an
 * explicit rebind — without it, a second tenant's rows land in the first
 * tenant's organization, which no test of a single batch would ever notice.
 */
#[MaxExceptions(1)]
final class ParseImportBatch implements ShouldQueue
{
    use Queueable;

    /** Rows written and executed per round trip. */
    private const int CHUNK = 200;

    /** Minutes the scanner gets before the batch gives up. */
    private const int SCAN_WAIT_MINUTES = 30;

    /** Seconds to wait for the scanner before asking again. */
    private const int SCAN_RETRY_AFTER = 10;

    public function __construct(
        private readonly string $batchId,
        private readonly string $organizationId,
        private readonly string $userId,
        private readonly bool $onlyFailures = false,
    ) {}

    public function retryUntil(): DateTimeInterface
    {
        return now()->addMinutes(self::SCAN_WAIT_MINUTES);
    }

    public function handle(ImportRegistry $imports, ImportRunner $runner): void
    {
        $organization = Organization::query()->findOrFail($this->organizationId);

        OrganizationContext::run($organization, function () use ($imports, $runner): void {
            $batch = ImportBatch::query()->findOrFail($this->batchId);
            $import = $imports->get($batch->import);
            $user = User::query()->findOrFail($this->userId);

            if ($this->onlyFailures) {
                $this->execute($batch, $import, $user, $runner, [ImportRow::FAILED, ImportRow::PENDING]);
                $batch->forceFill(['status' => 'complete'])->save();

                return;
            }

            if (! $this->readable($batch)) {
                return;
            }

            if (! $this->parse($batch, $import)) {
                return;
            }

            $this->execute($batch, $import, $user, $runner, [ImportRow::PENDING]);

            $batch->forceFill(['status' => 'complete'])->save();
        });
    }

    /**
     * The worker gave up, so the batch must not stay pending for ever and keep
     * the page polling. Runs outside the job's organization rebind, hence the
     * explicit bypass of the organization scope.
     */
    public function failed(Throwable $exception): void
    {
        RowSecurity::bypass(fn (): int => ImportBatch::withoutOrganizationScope()
            ->whereKey($this->batchId)
            ->where('status', 'pending')
            ->update(['status' => 'failed']));
    }

    /**
     * Whether the uploaded bytes may be opened at all.
     *
     * An upload nobody has scanned yet is not a failure, it is a job that
     * arrived before the scanner finished, so it goes back on the queue. An
     * upload the scanner refused ends the batch.
     */
    private function readable(ImportBatch $batch): bool
    {
        $upload = $batch->tempUpload;

        if (! $upload instanceof TempUpload) {
            $batch->forceFill(['status' => 'failed'])->save();

            return false;
        }

        if ($upload->scanned_at === null) {
            $this->release(self::SCAN_RETRY_AFTER);

            return false;
        }

        if (! resolve(PromoteTempUpload::class)->handle($upload)) {
            $batch->forceFill(['status' => 'rejected'])->save();

            return false;
        }

        return true;
    }

    /**
     * Stream the file into rows, a chunk at a time. A file that cannot be read
     * rejects the batch and leaves no rows behind.
     */
    private function parse(ImportBatch $batch, ImportContract $import): bool
    {
        $upload = $batch->tempUpload;
        assert($upload instanceof TempUpload);

        // A second attempt of this job must not store the file twice.
        $batch->rows()->where('status', ImportRow::PENDING)->delete();

        try {
            $rows = resolve(SpreadsheetRows::class)->read($upload->disk, $upload->path);

            $stored = 0;

            LazyCollection::make(fn (): Generator => yield from $this->lines($rows, $import))
                ->chunk(self::CHUNK)
                ->each(function (LazyCollection $chunk) use ($batch, &$stored): void {
                    $stored += $chunk->count();

                    if ($stored > config()->integer('uploads.max_rows')) {
                        throw UnreadableSpreadsheet::tooManyRows();
                    }

                    $batch->rows()->createMany($chunk->all());
                });
        } catch (UnreadableSpreadsheet|OpenSpoutException|ErrorException) {
            // ErrorException: the XML reader warns, rather than throws, on a sheet cut short.
            $batch->rows()->delete();
            $batch->forceFill(['status' => 'unreadable'])->save();

            return false;
        }

        return true;
    }

    /**
     * @param  Generator<int, list<string>>  $rows
     * @return Generator<int, array<string, mixed>>
     */
    private function lines(Generator $rows, ImportContract $import): Generator
    {
        foreach ($rows as $number => $values) {
            // The first line is the heading row the template wrote.
            if ($number === 1) {
                continue;
            }

            $data = [];

            foreach ($import->columns() as $index => $column) {
                $data[$column] = mb_trim($values[$index] ?? '');
            }

            yield ['line_number' => $number, 'data' => $data, 'status' => ImportRow::PENDING];
        }
    }

    /**
     * Run every row in the batch that currently holds one of these statuses.
     *
     * @param  list<string>  $statuses
     */
    private function execute(
        ImportBatch $batch,
        ImportContract $import,
        User $user,
        ImportRunner $runner,
        array $statuses,
    ): void {
        $batch->rows()
            ->whereIn('status', $statuses)
            ->chunkById(self::CHUNK, function (Collection $rows) use ($import, $user, $runner): void {
                foreach ($rows as $row) {
                    $runner->runRow($import, $user, $row);
                }
            });
    }
}
