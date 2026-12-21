<?php

declare(strict_types=1);

namespace App\Billing;

/**
 * Reads the credit packs from config/billing.php. A pack without a Stripe
 * price, or with a credit that is not positive, is not for sale and is left out.
 */
final class CreditPackCatalog
{
    /**
     * @return array<string, CreditPack>
     */
    public function all(): array
    {
        $packs = [];

        foreach (config()->array('billing.credit_packs') as $key => $definition) {
            $price = is_array($definition) ? ($definition['stripe_price'] ?? null) : null;
            $micros = is_array($definition) ? ($definition['credit_micros'] ?? null) : null;

            if (! is_string($key) || ! is_string($price) || $price === '' || ! is_int($micros) || $micros <= 0) {
                continue;
            }

            $name = $definition['name'] ?? null;

            $packs[$key] = new CreditPack($key, is_string($name) ? $name : $key, $micros, $price);
        }

        return $packs;
    }

    public function find(string $key): ?CreditPack
    {
        return $this->all()[$key] ?? null;
    }
}
