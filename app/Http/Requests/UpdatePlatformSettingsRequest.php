<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\SignupMode;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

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
            'allowed_email_senders' => ['nullable', 'string', 'max:5000'],
        ];
    }

    /**
     * @return list<Closure(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $value = $this->input('allowed_email_senders');

            foreach (explode("\n", is_string($value) ? $value : '') as $line) {
                $isDomain = preg_match('/\A(?:[a-z0-9](?:[a-z0-9-]*[a-z0-9])?\.)+[a-z]{2,}\z/', $line) === 1;
                $isAddress = filter_var($line, FILTER_VALIDATE_EMAIL) !== false;

                if ($line !== '' && ! $isDomain && ! $isAddress) {
                    $validator->errors()->add('allowed_email_senders', __('ui.email_blocking.invalid_entry', ['entry' => $line]));
                }
            }
        }];
    }

    /**
     * One entry per line, lower case, trimmed, unique and sorted.
     */
    protected function prepareForValidation(): void
    {
        $value = $this->input('allowed_email_senders');

        if (is_string($value)) {
            $lines = array_map(static fn (string $line): string => Str::lower(mb_trim($line)), explode("\n", str_replace("\r", '', $value)));

            $this->merge(['allowed_email_senders' => implode("\n", collect($lines)->filter()->unique()->sort()->values()->all())]);
        }
    }
}
