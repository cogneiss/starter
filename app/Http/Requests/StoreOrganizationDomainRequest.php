<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\DomainPurpose;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The organization is deliberately absent: a claim belongs to the organization
 * the session is acting in. The hostname itself is judged by the action.
 */
final class StoreOrganizationDomainRequest extends FormRequest
{
    /**
     * @return array<string, array<mixed>>
     */
    public function rules(): array
    {
        return [
            'domain' => ['required', 'string', 'max:253'],
            'purpose' => ['required', Rule::enum(DomainPurpose::class)],
        ];
    }
}
