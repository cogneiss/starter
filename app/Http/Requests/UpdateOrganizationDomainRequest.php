<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\DomainJoinMode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Join settings of an email domain. A null mode switches domain join off. The
 * role must be a role of this organization and never the protected owner role;
 * that is checked by UpdateOrganizationDomainJoin.
 */
final class UpdateOrganizationDomainRequest extends FormRequest
{
    /**
     * @return array<string, array<mixed>>
     */
    public function rules(): array
    {
        return [
            'join_mode' => ['nullable', Rule::enum(DomainJoinMode::class)],
            'join_role' => ['nullable', 'string', 'max:125'],
        ];
    }
}
