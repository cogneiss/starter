<?php

declare(strict_types=1);

namespace App\Billing;

use InvalidArgumentException;

/**
 * One entry of the plan catalog in config/billing.php.
 */
final readonly class Plan
{
    /** Stripe Checkout needs a trial to end at least 48 hours ahead. */
    private const int MINIMUM_TRIAL_DAYS = 3;

    /**
     * @param  array{monthly: string|null, yearly: string|null}  $stripePrices
     * @param  array<string, bool>  $features
     * @param  array{monthly: int, yearly: int}  $aiCreditMicros
     * @param  array{monthly: int|null, yearly: int|null}  $amountsMicros
     * @param  array<string, array{monthly: string|null, yearly: string|null}>  $meteredPrices  the usage price of each meter, by interval
     */
    public function __construct(
        public string $key,
        public string $name,
        public array $stripePrices,
        public int $includedSeats,
        public ?int $maxSeats,
        public array $features,
        public ?string $apiRateTier,
        public array $aiCreditMicros = ['monthly' => 0, 'yearly' => 0],
        public ?int $trialDays = null,
        public ?int $trialCreditMicros = null,
        public array $amountsMicros = ['monthly' => null, 'yearly' => null],
        public array $meteredPrices = [],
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
        /** @var array{monthly?: mixed, yearly?: mixed, trial?: mixed} $credit */
        $credit = is_array($definition['ai_credit_micros'] ?? null) ? $definition['ai_credit_micros'] : [];
        /** @var array{monthly?: mixed, yearly?: mixed} $amounts */
        $amounts = is_array($definition['amounts'] ?? null) ? $definition['amounts'] : [];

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
            aiCreditMicros: [
                'monthly' => is_numeric($credit['monthly'] ?? null) ? max(0, (int) $credit['monthly']) : 0,
                'yearly' => is_numeric($credit['yearly'] ?? null) ? max(0, (int) $credit['yearly']) : 0,
            ],
            trialDays: self::trialDaysFrom($key, $definition['trial_days'] ?? null),
            trialCreditMicros: is_numeric($credit['trial'] ?? null) ? max(0, (int) $credit['trial']) : null,
            amountsMicros: [
                'monthly' => self::amountFrom($amounts['monthly'] ?? null),
                'yearly' => self::amountFrom($amounts['yearly'] ?? null),
            ],
            meteredPrices: self::meteredPricesFrom($definition['metered_prices'] ?? null),
        );
    }

    public function hasPrice(string $price): bool
    {
        return in_array($price, array_filter($this->stripePrices, $this->isSet(...)), true);
    }

    /**
     * The AI credit, in micros, granted for one paid period of the interval.
     */
    public function aiCreditMicros(string $interval): int
    {
        return $this->aiCreditMicros[$interval] ?? 0;
    }

    /**
     * The list price, in micros, of one seat for one interval, or null when it
     * is unknown. A blank or negative amount is unknown, never 0.
     */
    public function amountMicros(string $interval): ?int
    {
        $amount = $this->amountsMicros[$interval] ?? null;

        return $amount !== null && $amount >= 0 ? $amount : null;
    }

    /**
     * The usage price of a meter for one interval, or null when it has none.
     */
    public function meteredPrice(string $meter, string $interval): ?string
    {
        return $this->meteredPrices[$meter][$interval] ?? null;
    }

    /**
     * Every Stripe price the plan is sold at, whatever the interval.
     *
     * @return list<string>
     */
    public function priceIds(): array
    {
        $ids = [];

        foreach ($this->stripePrices as $price) {
            if ($price !== null) {
                $ids[] = $price;
            }
        }

        return $ids;
    }

    /**
     * Every usage price of the plan, whatever meter or interval.
     *
     * @return list<string>
     */
    public function meteredPriceIds(): array
    {
        $ids = [];

        foreach ($this->meteredPrices as $prices) {
            foreach ($prices as $price) {
                if ($price !== null) {
                    $ids[] = $price;
                }
            }
        }

        return $ids;
    }

    /**
     * The interval whose Stripe price is `$price`, or null.
     */
    public function intervalForPrice(string $price): ?string
    {
        foreach ($this->stripePrices as $interval => $id) {
            if ($this->isSet($id) && $id === $price) {
                return $interval;
            }
        }

        return null;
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

    /**
     * @return array<string, array{monthly: string|null, yearly: string|null}>
     */
    private static function meteredPricesFrom(mixed $definition): array
    {
        $prices = [];

        foreach (is_array($definition) ? $definition : [] as $meter => $intervals) {
            $monthly = is_array($intervals) ? ($intervals['monthly'] ?? null) : null;
            $yearly = is_array($intervals) ? ($intervals['yearly'] ?? null) : null;

            $prices[(string) $meter] = [
                'monthly' => is_string($monthly) && $monthly !== '' ? $monthly : null,
                'yearly' => is_string($yearly) && $yearly !== '' ? $yearly : null,
            ];
        }

        return $prices;
    }

    /**
     * A display amount is a whole, non-negative number of micros. Anything else
     * (blank, 0.99, -5, text) is unknown, never a truncated price or 0.
     */
    private static function amountFrom(mixed $value): ?int
    {
        $amount = filter_var($value, FILTER_VALIDATE_INT);

        return is_int($amount) && $amount >= 0 ? $amount : null;
    }

    /**
     * Null, a blank string and 0 mean no trial.
     */
    private static function trialDaysFrom(string $key, mixed $value): ?int
    {
        if (blank($value) || $value === 0 || $value === '0') {
            return null;
        }

        $days = filter_var($value, FILTER_VALIDATE_INT);

        throw_if(
            $days === false || $days < self::MINIMUM_TRIAL_DAYS,
            InvalidArgumentException::class,
            "billing.plans.{$key}.trial_days must be at least ".self::MINIMUM_TRIAL_DAYS.' days, or blank for no trial.',
        );

        return $days;
    }

    private function isSet(?string $price): bool
    {
        return $price !== null && $price !== '';
    }
}
