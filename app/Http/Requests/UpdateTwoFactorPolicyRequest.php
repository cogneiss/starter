<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Organization;
use App\Support\OrganizationContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateTwoFactorPolicyRequest extends FormRequest
{
    private const int MAX_GRACE_DAYS = 90;

    /**
     * @return array<string, array<mixed>|string>
     */
    public function rules(): array
    {
        $organization = resolve(OrganizationContext::class)->get();
        assert($organization instanceof Organization);

        return [
            'role_ids' => ['present', 'array'],
            'role_ids.*' => ['integer', Rule::exists('roles', 'id')->where('organization_id', $organization->id)],
            'grace_days' => ['required', 'integer', 'between:0,'.self::MAX_GRACE_DAYS],
        ];
    }

    /**
     * @return list<int>
     */
    public function roleIds(): array
    {
        return array_values($this->collect('role_ids')->map(fn (mixed $id): int => is_numeric($id) ? (int) $id : 0)->all());
    }

    public function graceDays(): int
    {
        return $this->integer('grace_days');
    }
}
