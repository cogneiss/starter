<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\WaitlistStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class DecideWaitlistEntryRequest extends FormRequest
{
    /**
     * @return array<string, array<mixed>>
     */
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::enum(WaitlistStatus::class)->except(WaitlistStatus::Pending)],
        ];
    }
}
