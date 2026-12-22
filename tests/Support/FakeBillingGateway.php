<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Billing\BillingGateway;
use App\Models\Organization;

/**
 * Records what the application asked Stripe to do. Bind it with
 * `FakeBillingGateway::bind()`; nothing leaves the process.
 */
final class FakeBillingGateway implements BillingGateway
{
    /** @var list<array{0: string, 1: string, 2: mixed}> */
    public array $calls = [];

    /** @var list<string> */
    public array $returnUrls = [];

    public static function bind(): self
    {
        $fake = new self();

        app()->instance(BillingGateway::class, $fake);

        return $fake;
    }

    public function checkoutUrl(Organization $organization, string $price, int $quantity, string $successUrl, string $cancelUrl, ?int $trialDays = null): string
    {
        $this->calls[] = ['checkoutUrl', $organization->id, [$price, $quantity]];
        $this->returnUrls = [$successUrl, $cancelUrl];

        return 'https://checkout.test/session';
    }

    public function paymentCheckoutUrl(Organization $organization, string $price, array $metadata, string $successUrl, string $cancelUrl): string
    {
        $this->calls[] = ['paymentCheckoutUrl', $organization->id, [$price, $metadata]];
        $this->returnUrls = [$successUrl, $cancelUrl];

        return 'https://checkout.test/pack';
    }

    public function portalUrl(Organization $organization, string $returnUrl): string
    {
        $this->calls[] = ['portalUrl', $organization->id, $returnUrl];
        $this->returnUrls = [$returnUrl];

        return 'https://portal.test/session';
    }

    public function updateQuantity(Organization $organization, int $quantity): void
    {
        $this->calls[] = ['updateQuantity', $organization->id, $quantity];
    }

    public function cancelNow(Organization $organization): void
    {
        $this->calls[] = ['cancelNow', $organization->id, null];
    }

    public function cancelAtPeriodEnd(Organization $organization): void
    {
        $this->calls[] = ['cancelAtPeriodEnd', $organization->id, null];
    }

    public function resume(Organization $organization): void
    {
        $this->calls[] = ['resume', $organization->id, null];
    }

    /**
     * @return list<string>
     */
    public function methods(): array
    {
        return array_column($this->calls, 0);
    }
}
