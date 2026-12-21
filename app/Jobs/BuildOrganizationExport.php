<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Contracts\OrganizationAware;
use App\Enums\OrganizationExportStatus;
use App\Models\Activity;
use App\Models\Organization;
use App\Models\OrganizationExport;
use App\Models\TempUpload;
use App\Notifications\OrganizationExportReady;
use App\Queue\Middleware\WithOrganizationContext;
use App\Support\OrganizationAccessExport;
use App\Support\OrganizationExportManifest;
use App\Support\RowSecurity;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Throwable;
use ZipArchive;

/**
 * Builds the zip of everything one organization owns: a JSON-lines file per
 * organization-owned table, the memberships and roles, its promoted uploads and its logo, with a manifest
 * of row counts and checksums. Runs inside the organization's context, so the
 * fail-closed scope decides which rows exist; nothing is filtered by hand.
 */
final class BuildOrganizationExport implements OrganizationAware, ShouldQueue
{
    use Queueable;

    public function __construct(
        private readonly string $organizationId,
        private readonly string $exportId,
    ) {}

    public function organizationId(): string
    {
        return $this->organizationId;
    }

    /**
     * @return list<object>
     */
    public function middleware(): array
    {
        return [new WithOrganizationContext];
    }

    public function handle(OrganizationExportManifest $manifest): void
    {
        $export = OrganizationExport::query()->findOrFail($this->exportId);
        $export->forceFill(['status' => OrganizationExportStatus::Building])->save();

        $work = storage_path('app/organization-export-'.$export->id);
        File::ensureDirectoryExists($work);

        try {
            $this->build($export, $manifest, resolve(OrganizationAccessExport::class), $work);
        } catch (Throwable $throwable) {
            report($throwable);

            // A fixed message key, never the exception text: that can carry a
            // path or a row value.
            $export->forceFill([
                'status' => OrganizationExportStatus::Failed,
                'failure_reason' => 'organization_export.failed',
            ])->save();
        } finally {
            File::deleteDirectory($work);
        }

        if ($export->status === OrganizationExportStatus::Ready) {
            // The archive is finished and saved; a failure to announce it must
            // not flip it to failed.
            rescue(fn () => $this->announce($export));
        }
    }

    /**
     * The worker gave up (a timeout or a crash the catch above never saw), so
     * the row must not stay in building for ever. Runs outside the job
     * middleware, hence no organization context is bound here.
     */
    public function failed(Throwable $exception): void
    {
        RowSecurity::bypass(fn (): int => OrganizationExport::withoutOrganizationScope()
            ->whereKey($this->exportId)
            ->whereIn('status', [OrganizationExportStatus::Pending, OrganizationExportStatus::Building])
            ->update(['status' => OrganizationExportStatus::Failed, 'failure_reason' => 'organization_export.failed']));
    }

    private function build(OrganizationExport $export, OrganizationExportManifest $manifest, OrganizationAccessExport $access, string $work): void
    {
        $organization = Organization::query()->findOrFail($this->organizationId);

        $zipPath = $work.'/export.zip';
        $zip = new ZipArchive();
        throw_unless($zip->open($zipPath, ZipArchive::CREATE) === true, 'Cannot open the archive.');

        $files = [];

        foreach ($manifest->models() as $class) {
            $model = new $class;
            $rows = (function () use ($class, $manifest, $model): iterable {
                foreach ($class::query()->toBase()->cursor() as $row) {
                    yield $manifest->visible($model, get_object_vars($row));
                }
            })();

            $files[] = $this->addLines($zip, $work, $model->getTable(), $model->getTable(), $rows);
        }

        $files[] = $this->addLines($zip, $work, 'memberships', 'organization_memberships', $access->memberships($organization->id));
        $files[] = $this->addLines($zip, $work, 'roles', 'roles', $access->roles($organization->id));

        foreach (TempUpload::query()->whereNotNull('promoted_at')->cursor() as $upload) {
            $local = $this->copyToWork($upload->disk, $upload->path, "{$work}/upload-{$upload->id}");

            if ($local !== null) {
                $name = "uploads/{$upload->id}-".basename($upload->original_name);
                $zip->addFile($local, $name);
                $files[] = ['file' => $name, 'table' => null, 'rows' => null, 'sha256' => $this->digest($local)];
            }
        }

        $logo = $organization->logo_path;

        if (is_string($logo) && $logo !== '') {
            $local = $this->copyToWork('public', $logo, "{$work}/logo");

            if ($local !== null) {
                $name = 'logo/'.basename($logo);
                $zip->addFile($local, $name);
                $files[] = ['file' => $name, 'table' => null, 'rows' => null, 'sha256' => $this->digest($local)];
            }
        }

        $zip->addFromString('manifest.json', json_encode($manifest->document($organization, $files), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        throw_unless($zip->close(), 'Cannot write the archive.');

        $target = "organization-exports/{$organization->id}/{$export->id}.zip";
        $stream = fopen($zipPath, 'r');
        throw_if($stream === false, 'Cannot read the archive.');
        $written = Storage::disk($export->disk)->writeStream($target, $stream);
        fclose($stream);
        throw_unless($written, 'Cannot store the archive.');

        $export->forceFill([
            'status' => OrganizationExportStatus::Ready,
            'path' => $target,
            'size_bytes' => (int) filesize($zipPath),
            'checksum_sha256' => $this->digest($zipPath),
            'failure_reason' => null,
            'completed_at' => now(),
            'expires_at' => now()->addDays(config()->integer('organizations.export_retention_days')),
        ])->save();
    }

    /**
     * Writes one JSON-lines file into the archive and returns its manifest entry.
     *
     * @param  iterable<int, array<array-key, mixed>>  $rows
     * @return array{file: string, table: string, rows: int, sha256: string}
     */
    private function addLines(ZipArchive $zip, string $work, string $name, string $table, iterable $rows): array
    {
        $path = "{$work}/{$name}.jsonl";
        $handle = fopen($path, 'w');
        throw_if($handle === false, 'Cannot open a work file.');

        $count = 0;

        foreach ($rows as $row) {
            fwrite($handle, json_encode($row, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n");
            $count++;
        }

        fclose($handle);

        $zip->addFile($path, "{$name}.jsonl");

        return ['file' => "{$name}.jsonl", 'table' => $table, 'rows' => $count, 'sha256' => $this->digest($path)];
    }

    private function announce(OrganizationExport $export): void
    {
        Activity::query()->create([
            'organization_id' => $export->organization_id,
            'log_name' => 'audit',
            'description' => 'An organization data export is ready.',
            'event' => 'export.ready',
            'causer_type' => $export->requestedBy?->getMorphClass(),
            'causer_id' => $export->requested_by_id,
            'properties' => ['export_id' => $export->id],
        ]);

        $export->requestedBy?->notify(new OrganizationExportReady);
    }

    private function copyToWork(string $disk, string $path, string $destination): ?string
    {
        $stream = Storage::disk($disk)->readStream($path);

        if ($stream === null) {
            return null;
        }

        $target = fopen($destination, 'w');
        throw_if($target === false, 'Cannot open a work file.');

        stream_copy_to_stream($stream, $target);
        fclose($stream);
        fclose($target);

        return $destination;
    }

    private function digest(string $path): string
    {
        $digest = hash_file('sha256', $path);

        throw_if($digest === false, 'Cannot read a file to checksum it.');

        return $digest;
    }
}
