<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Rules\IpRange;
use App\Support\ApiAbilities;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * The organization is deliberately absent from these rules: a token belongs to
 * the organization the session is acting in, and nothing the request says can
 * change that.
 */
final class StoreApiTokenRequest extends FormRequest
{
    /**
     * @return array<string, array<mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:60'],
            'abilities' => ['required', 'array'],
            'abilities.*' => ['string', Rule::in(ApiAbilities::all())],
            'expires_at' => ['nullable', 'date', 'after:now'],
            'allowed_ip_ranges' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * The textarea sends one address or range per line; blank lines are dropped.
     *
     * @return list<string>
     */
    public function allowedIpRanges(): array
    {
        return $this->ipLines();
    }

    /**
     * @return list<Closure(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $lines = $this->ipLines();

            if (count($lines) > 20) {
                $validator->errors()->add('allowed_ip_ranges', __('Use at most 20 addresses.'));

                return;
            }

            foreach ($lines as $line) {
                if (! IpRange::isValid($line)) {
                    $validator->errors()->add('allowed_ip_ranges', __('":line" is not an IP address or a CIDR range.', ['line' => $line]));

                    return;
                }
            }
        }];
    }

    /**
     * @return list<string>
     */
    private function ipLines(): array
    {
        $raw = $this->input('allowed_ip_ranges');

        if (! is_string($raw)) {
            return [];
        }

        return array_values(array_filter(array_map(trim(...), explode("\n", str_replace("\r", '', $raw))), fn (string $line): bool => $line !== ''));
    }
}
