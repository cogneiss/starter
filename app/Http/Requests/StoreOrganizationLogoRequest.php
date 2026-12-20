<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * PNG, JPEG and WebP only. SVG is refused because it can carry script, and the
 * type is read from the file's bytes, not from its name.
 */
final class StoreOrganizationLogoRequest extends FormRequest
{
    /**
     * @return array<string, array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'logo' => [
                'required',
                'file',
                'mimetypes:image/png,image/jpeg,image/webp',
                'max:1024',
                'dimensions:max_width=1024,max_height=1024',
            ],
        ];
    }
}
