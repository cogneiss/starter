<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Organization;
use App\Models\TempUpload;
use App\Support\GdAvailability;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Sets or removes an organization's logo.
 *
 * A new logo arrives as a scanned temporary upload and is copied to the public
 * disk only after {@see PromoteTempUpload} lets it out of quarantine. The copy
 * is re-encoded, which drops any metadata the file carried.
 */
final readonly class UpdateOrganizationLogo
{
    private const array EXTENSIONS = [
        'image/png' => 'png',
        'image/jpeg' => 'jpg',
        'image/webp' => 'webp',
    ];

    public function __construct(private PromoteTempUpload $promote, private GdAvailability $gd) {}

    public function handle(Organization $organization, TempUpload $upload): Organization
    {
        $bytes = null;

        if ($this->promote->handle($upload)) {
            $bytes = Storage::disk($upload->disk)->get($upload->path);
        }

        Storage::disk($upload->disk)->delete($upload->path);

        $extension = self::EXTENSIONS[$upload->mime] ?? null;

        if (! is_string($bytes) || $extension === null) {
            throw ValidationException::withMessages(['logo' => __('ui.organization_logo.refused')]);
        }

        $path = "organization-logos/{$organization->id}/".Str::random(40).".{$extension}";

        Storage::disk('public')->put($path, $this->reencode($bytes, $extension));

        $this->deleteStored($organization);

        $organization->forceFill(['logo_path' => $path])->save();

        return $organization;
    }

    public function remove(Organization $organization): Organization
    {
        $this->deleteStored($organization);

        $organization->forceFill(['logo_path' => null])->save();

        return $organization;
    }

    private function deleteStored(Organization $organization): void
    {
        if ($organization->logo_path !== null) {
            Storage::disk('public')->delete($organization->logo_path);
        }
    }

    /**
     * Known limit: without the GD extension the uploaded bytes are stored as
     * they arrived, metadata included. Install ext-gd, or swap this for
     * Imagick, to strip it.
     */
    private function reencode(string $bytes, string $extension): string
    {
        if (! $this->gd->isAvailable()) {
            return $bytes;
        }

        $image = @imagecreatefromstring($bytes);

        if ($image === false) {
            throw ValidationException::withMessages(['logo' => __('ui.organization_logo.refused')]);
        }

        ob_start();

        if ($extension === 'png') {
            imagepng($image);
        } elseif ($extension === 'webp') {
            imagewebp($image);
        } else {
            imagejpeg($image);
        }

        return (string) ob_get_clean();
    }
}
