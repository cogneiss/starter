<?php

declare(strict_types=1);

namespace App\Models;

use App\Concerns\BelongsToOrganization;
use Database\Factories\MediaFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Spatie\MediaLibrary\MediaCollections\Models\Media as BaseMedia;

/**
 * A file attached to a model, owned by an organization. The key stays the
 * package's bigint, so HasUuids is not used; model_id is the attached model's UUID.
 */
final class Media extends BaseMedia
{
    use BelongsToOrganization;

    /** @use HasFactory<MediaFactory> */
    use HasFactory;
}
