<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Organization;
use App\Rules\IpRange;
use App\Support\OrganizationContext;
use App\Support\OrganizationNetworkPolicy;
use Closure;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

final class UpdateOrganizationSecurityRequest extends FormRequest
{
    private const int MAX_RANGES = 50;

    /**
     * @return array<string, array<mixed>|string>
     */
    public function rules(): array
    {
        $min = config()->integer('organizations.idle_timeout_bounds.min');
        $max = config()->integer('organizations.idle_timeout_bounds.max');

        return [
            'allowed_ip_ranges' => ['present', 'array', 'max:'.self::MAX_RANGES],
            'allowed_ip_ranges.*.cidr' => ['required', 'string', new IpRange],
            'allowed_ip_ranges.*.label' => ['nullable', 'string', 'max:100'],
            'idle_timeout_minutes' => ['nullable', 'integer', 'between:'.$min.','.$max],
            'confirm_lockout' => ['sometimes', 'boolean'],
            'password' => ['required_if_accepted:confirm_lockout', 'nullable', 'string', 'current_password'],
        ];
    }

    /**
     * Saving a list that does not contain the saver's own address would end
     * the session, so it is refused unless the saver confirmed it with their
     * password.
     */
    /**
     * @return list<Closure(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty() || $this->boolean('confirm_lockout')) {
                    return;
                }

                $organization = resolve(OrganizationContext::class)->get();
                assert($organization instanceof Organization);

                $candidate = new Organization;
                $candidate->forceFill(['allowed_ip_ranges' => $this->ranges()]);

                if (! resolve(OrganizationNetworkPolicy::class)->allows($candidate, $this->ip())) {
                    $validator->errors()->add(
                        'allowed_ip_ranges',
                        __('This list does not include your current address, :ip. Saving it would lock you out.', ['ip' => (string) $this->ip()]),
                    );
                }
            },
        ];
    }

    /**
     * The submitted ranges, an empty label stored as null. Only meaningful
     * once validation has passed, which guarantees every entry has a cidr.
     *
     * @return list<array{cidr: string, label: string|null}>
     */
    public function ranges(): array
    {
        /** @var list<array{cidr: string, label?: string|null}> $entries */
        $entries = $this->validated('allowed_ip_ranges');

        return array_map(fn (array $entry): array => [
            'cidr' => $entry['cidr'],
            'label' => ($entry['label'] ?? '') !== '' ? $entry['label'] : null,
        ], $entries);
    }
}
