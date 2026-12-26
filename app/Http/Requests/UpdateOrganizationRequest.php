<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Organization;
use App\Rules\NotReservedSlug;
use App\Support\OrganizationContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateOrganizationRequest extends FormRequest
{
    /**
     * @return array<string, array<mixed>|string>
     */
    public function rules(): array
    {
        $organization = resolve(OrganizationContext::class)->get();
        assert($organization instanceof Organization);

        return [
            'name' => ['required', 'string', 'max:255'],

            'slug' => [
                'required',
                'string',
                'lowercase',
                'max:255',
                'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/',
                resolve(NotReservedSlug::class),
                Rule::unique(Organization::class)->ignore($organization->id),
            ],

            'require_two_factor' => ['required', 'boolean'],

            'brand_primary_color' => $this->hexRules(),

            'brand_accent_color' => $this->hexRules(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'brand_primary_color.regex' => __('ui.brand.invalid'),
            'brand_accent_color.regex' => __('ui.brand.invalid'),
        ];
    }

    /**
     * Anything but six hex digits would make the palette throw on every page of
     * the organization, so this is a safety control as well as validation. `\z`
     * rather than `$`, which also matches before a trailing newline.
     *
     * @return list<string>
     */
    private function hexRules(): array
    {
        return ['sometimes', 'nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}\z/'];
    }
}
