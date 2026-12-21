<?php

declare(strict_types=1);

namespace App\Billing;

/**
 * One entry of the plan catalog in config/billing.php.
 */
final readonly class Plan
{
    /**
     * @param  array{monthly: string|null, yearly: string|null}  $stripePrices
     * @param  array<string, bool>  $features
     */
    public function __construct(
        public string $key,
        public string $name,
        public array $stripePrices,
        public int $includedSeats,
        public ?int $maxSeats,
        public array $features,
        public ?string $apiRateTier,
    ) {}

    /**
     * @param  array<string, mixed>  $definition
     */
    public static function fromConfig(string $key, array $definition): self
    {
        /** @var array{monthly?: string|null, yearly?: string|null} $prices */
        $prices = is_array($definition['stripe_prices'] ?? null) ? $definition['stripe_prices'] : [];
        /** @var array<string, bool> $features */
        $features = is_array($definition['features'] ?? null) ? $definition['features'] : [];
        $maxSeats = $definition['max_seats'] ?? null;
        $tier = $definition['api_rate_tier'] ?? null;

        return new self(
            key: $key,
            name: is_string($definition['name'] ?? null) ? $definition['name'] : $key,
            stripePrices: [
                'monthly' => filled($prices['monthly'] ?? null) ? $prices['monthly'] : null,
                'yearly' => filled($prices['yearly'] ?? null) ? $prices['yearly'] : null,
            ],
            includedSeats: is_int($definition['included_seats'] ?? null) ? $definition['included_seats'] : 0,
            maxSeats: is_int($maxSeats) ? $maxSeats : null,
            features: $features,
            apiRateTier: is_string($tier) ? $tier : null,
        );
    }

    public function hasPrice(string $price): bool
    {
        return in_array($price, array_filter($this->stripePrices, $this->isSet(...)), true);
    }

    /**
     * The billing intervals that have a Stripe price, in catalog order.
     *
     * @return list<string>
     */
    public function intervals(): array
    {
        return array_keys(array_filter($this->stripePrices, $this->isSet(...)));
    }

    public function purchasable(): bool
    {
        return $this->intervals() !== [];
    }

    private function isSet(?string $price): bool
    {
        return $price !== null && $price !== '';
    }
}
