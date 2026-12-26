<?php

declare(strict_types=1);

namespace App\Actions;

use App\Enums\ExportFormat;
use App\Models\Activity;
use App\Resources\ResourceColumn;
use App\Resources\ResourceContract;
use App\Support\OrganizationContext;
use App\Support\ResourceQuery;
use App\Support\Spreadsheets\SpreadsheetWriter;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\File;
use Illuminate\Support\LazyCollection;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A list, as a spreadsheet.
 *
 * The export runs the same query the screen ran: the resource's own scoped
 * query, narrowed by the same term and filters. That matters more here than
 * anywhere else in the list kit — a screen that leaks one row shows one row,
 * while an export that loses its organization scope hands over the whole table
 * in a single file. So the scope is part of the builder, before a row is read,
 * and there is no filtering step afterwards for anyone to weaken.
 *
 * Rows are streamed rather than collected: an export is the one place a list has
 * no page size, and a tenant with a long history should not decide how much
 * memory the web server needs.
 */
final readonly class ExportResource
{
    /**
     * Rows per round trip while streaming. Big enough that a long export is not
     * dominated by query overhead, small enough to stay off the heap.
     */
    private const int CHUNK = 500;

    public function handle(ResourceContract $resource, ResourceQuery $query, ?Authenticatable $user, ExportFormat $format = ExportFormat::Csv): StreamedResponse
    {
        $columns = ResourceColumn::visibleTo($resource->columns(), $user);

        // Handing over a spreadsheet of an organization's data is itself an
        // auditable act, recorded before a single row leaves.
        $organizationId = resolve(OrganizationContext::class)->id();

        if ($organizationId !== null) {
            Activity::query()->create([
                'organization_id' => $organizationId,
                'log_name' => 'audit',
                'description' => 'exported '.$resource->key(),
                'event' => 'exported',
                'causer_type' => $user instanceof Model ? $user->getMorphClass() : null,
                'causer_id' => $user?->getAuthIdentifier(),
                'properties' => ['format' => $format->value],
            ]);
        }

        $rows = $query->applyTo($resource->scopedQuery(), $resource)
            ->with(ResourceQuery::relationsIn(array_column($columns, 'key')));

        if ($format === ExportFormat::Xlsx) {
            return $this->xlsx($resource, $columns, $rows);
        }

        return response()->streamDownload(function () use ($columns, $rows): void {
            $handle = fopen('php://output', 'w');

            throw_if($handle === false, RuntimeException::class, 'Cannot open the response stream.');

            fputcsv($handle, array_column($columns, 'label'), escape: '\\');

            foreach ($this->streamed($rows) as $record) {
                $fields = [];

                foreach ($columns as $column) {
                    $fields[] = $this->neutralized($column->valueFor($record));
                }

                fputcsv($handle, $fields, escape: '\\');
            }

            fclose($handle);
        }, $resource->key().'.csv', ['Content-Type' => ExportFormat::Csv->mime()]);
    }

    /**
     * Chunked by offset, so the order has to be total: a sort already ends on
     * the primary key, an unsorted list gets one here.
     *
     * @param  Builder<covariant Model>  $rows
     * @return LazyCollection<int, Model>
     */
    private function streamed(Builder $rows): LazyCollection
    {
        if (($rows->getQuery()->orders ?? []) === []) {
            $rows->orderBy($rows->getModel()->getQualifiedKeyName());
        }

        return $rows->lazy(self::CHUNK);
    }

    /**
     * A value a spreadsheet would run as a formula, made plain text: a leading
     * apostrophe is how Excel and Sheets are told to show it as typed.
     */
    private function neutralized(string $value): string
    {
        return $value !== '' && str_contains("=+-@\t\r", $value[0]) ? "'".$value : $value;
    }

    /**
     * The same rows as an xlsx file. The file is built inside the stream
     * callback, so every query runs where the caller's row-security bypass
     * applies, and it is unlinked as soon as it is open.
     *
     * Known limit: an xlsx sheet holds 1,048,576 rows; past that the export
     * fails and CSV is the way.
     *
     * @param  list<ResourceColumn>  $columns
     * @param  Builder<covariant Model>  $rows
     */
    private function xlsx(ResourceContract $resource, array $columns, Builder $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($columns, $rows): void {
            $lines = $this->streamed($rows)->map(
                fn (Model $record): array => array_map(fn (ResourceColumn $column): string => $column->valueFor($record), $columns),
            );

            $path = new SpreadsheetWriter()->write(LazyCollection::make([array_column($columns, 'label')])->concat($lines));

            $handle = fopen($path, 'rb');

            // Unlinked while open: a client that hangs up skips any cleanup
            // after the send, and the data stays readable through the handle.
            File::delete($path);

            throw_if($handle === false, RuntimeException::class, 'Cannot open the export file.');

            fpassthru($handle);
            fclose($handle);
        }, $resource->key().'.xlsx', ['Content-Type' => ExportFormat::Xlsx->mime()]);
    }
}
