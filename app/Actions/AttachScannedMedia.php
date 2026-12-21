<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Media;
use App\Models\TempUpload;
use App\Support\OrganizationContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\MediaLibrary\HasMedia;

/**
 * The only door a file walks through to become media.
 *
 * The upload has to be clean, which {@see PromoteTempUpload} decides; anything
 * unscanned or infected is refused. The temporary copy is deleted whether the
 * file was accepted or not, so a refused file never lingers in quarantine.
 */
final readonly class AttachScannedMedia
{
    private const array EXTENSIONS = [
        'image/png' => 'png',
        'image/jpeg' => 'jpg',
        'image/webp' => 'webp',
        'application/pdf' => 'pdf',
    ];

    public function __construct(private PromoteTempUpload $promote, private OrganizationContext $context) {}

    /**
     * @param  HasMedia&Model  $model
     */
    public function handle(HasMedia $model, TempUpload $upload, string $collection): Media
    {
        throw_unless(
            $upload->organization_id === $model->getAttribute('organization_id'),
            ModelNotFoundException::class,
        );

        $stream = null;

        if ($this->promote->handle($upload)) {
            $stream = Storage::disk($upload->disk)->readStream($upload->path);
        }

        $extension = self::EXTENSIONS[$upload->mime] ?? null;

        try {
            if (! is_resource($stream) || $extension === null) {
                throw ValidationException::withMessages([$collection => __('ui.media.refused')]);
            }

            $media = $this->context->runAs($upload->organization, fn () => $model
                ->addMediaFromStream($stream)
                ->usingName(pathinfo($upload->original_name, PATHINFO_FILENAME))
                ->usingFileName(Str::random(40).".{$extension}")
                ->toMediaCollection($collection));

            assert($media instanceof Media);

            return $media;
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }

            Storage::disk($upload->disk)->delete($upload->path);
        }
    }
}
