<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\SignupMode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdatePlatformSettingsRequest extends FormRequest
{
    /**
     * @return array<string, array<mixed>>
     */
    public function rules(): array
    {
        return [
            'signup_mode' => ['required', Rule::enum(SignupMode::class)],
            'ai_kill_switch' => ['required', 'boolean'],
        ];
    }
}
