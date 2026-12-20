<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The organization is deliberately absent: a grant belongs to the organization
 * the session is acting in, and nothing the request says can change that.
 */
final class StoreSupportAccessGrantRequest extends FormRequest
{
    /**
     * @return array<string, array<mixed>>
     */
    public function rules(): array
    {
        return [
            'hours' => ['required', 'integer', 'min:1', 'max:'.config()->integer('impersonation.grant_max_hours')],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }
}
