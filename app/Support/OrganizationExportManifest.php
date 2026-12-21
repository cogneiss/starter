<?php

declare(strict_types=1);

namespace App\Support;

use App\Concerns\BelongsToOrganization;
use App\Models\ApiIdempotencyKey;
use App\Models\Organization;
use App\Models\OrganizationExport;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use ReflectionClass;
use SplFileInfo;

/**
 * What an organization export holds, and what it must never hold.
 *
 * The table list is discovered, not written down: every model that uses
 * BelongsToOrganization is exported, so a model added later is covered without
 * anyone remembering to list it.
 */
final class OrganizationExportManifest
{
    /**
     * Columns that carry a credential, whatever the model hides. Webhook
     * secrets, token hashes, signatures and passwords never leave the database.
     */
    private const string SENSITIVE_COLUMN = '/(^|_)(secret|password|signature|hash)$|^token$|^remember_token$/';

    /**
     * Models that are not the organization's own data: the export's own
     * bookkeeping.
     *
     * @var list<class-string<Model>>
     */
    private const array EXCLUDED_MODELS = [ApiIdempotencyKey::class, OrganizationExport::class];

    /**
     * @return list<class-string<Model>>
     */
    public function models(): array
    {
        $models = [];

        foreach (File::allFiles(app_path('Models')) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $class = $this->classOf($file);

            if (! class_exists($class)
                || ! is_subclass_of($class, Model::class)
                || new ReflectionClass($class)->isAbstract()
                || ! in_array(BelongsToOrganization::class, class_uses_recursive($class), true)
                || in_array($class, self::EXCLUDED_MODELS, true)) {
                continue;
            }

            $models[] = $class;
        }

        sort($models);

        return $models;
    }

    /**
     * Whether a column may appear in an export of this model.
     */
    public function exportsColumn(Model $model, string $column): bool
    {
        return ! in_array($column, $model->getHidden(), true)
            && preg_match(self::SENSITIVE_COLUMN, $column) !== 1;
    }

    /**
     * @param  array<array-key, mixed>  $row
     * @return array<array-key, mixed>
     */
    public function visible(Model $model, array $row): array
    {
        return array_filter(
            $row,
            fn (string $column): bool => $this->exportsColumn($model, $column),
            ARRAY_FILTER_USE_KEY,
        );
    }

    /**
     * @param  list<array{file: string, table: string|null, rows: int|null, sha256: string}>  $files
     * @return array<string, mixed>
     */
    public function document(Organization $organization, array $files): array
    {
        return [
            'organization' => ['id' => $organization->id, 'name' => $organization->name, 'slug' => $organization->slug],
            'app_version' => config()->string('app.name').' '.config()->string('app.version', 'unversioned'),
            'generated_at' => now()->toIso8601String(),
            'files' => $files,
        ];
    }

    /**
     * @return class-string
     */
    private function classOf(SplFileInfo $file): string
    {
        $relative = Str::after($file->getPathname(), app_path('Models').DIRECTORY_SEPARATOR);

        /** @var class-string $class */
        $class = Str::of($relative)->replace(DIRECTORY_SEPARATOR, '\\')->before('.php')->prepend('App\\Models\\')->toString();

        return $class;
    }
}
