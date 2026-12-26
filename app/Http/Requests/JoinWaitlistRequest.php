<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Rules\NotDisposableEmail;
use App\Rules\ValidEmail;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

final class JoinWaitlistRequest extends FormRequest
{
    /**
     * @return array<string, array<mixed>>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'max:255', 'email', new ValidEmail, new NotDisposableEmail],
            'name' => ['nullable', 'string', 'max:255'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => Str::lower(mb_trim($this->string('email')->value()))]);
        }
    }
}
