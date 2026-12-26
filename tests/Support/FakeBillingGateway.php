<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Billing\BillingGateway;
use App\Enums\AutoTopUpCharge;
use App\Models\Organization;
use Carbon\CarbonInterface;
use Closure;
use RuntimeException;
use Throwable;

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

    /** @var list<list<string>> the usage prices of each Checkout, in order */
    public array $meteredPrices = [];

    /** @var list<array{eventName: string, quantity: int, identifier: string, at: string}> */
    public array $usage = [];

    /** Records the event, then throws: Stripe got it and the caller never heard. */
    public bool $failAfterSend = false;

    /** What createCreditInvoice answers: an invoice id, or null for an organization with no card. */
    public ?string $creditInvoiceId = 'in_fake';

    public AutoTopUpCharge $charge = AutoTopUpCharge::Paid;

    public bool $voided = true;

    /** @var list<string> the credit invoices Stripe collected, each once */
    public array $paidInvoices = [];

    /** Thrown once by the call it names, after the call is recorded: a crash of unknown outcome. */
    public ?Throwable $createFails = null;

    public ?Throwable $finalizeFails = null;

    public ?Throwable $payFails = null;

    /** Run once while the call it names is on its way: what another worker or person does meanwhile. */
    public ?Closure $duringCreate = null;

    public ?Closure $duringPay = null;

    public ?Closure $duringVoid = null;

    public static function bind(): self
    {
        $fake = new self();

        app()->instance(BillingGateway::class, $fake);

        return $fake;
    }

    public function checkoutUrl(Organization $organization, string $price, int $quantity, string $successUrl, string $cancelUrl, ?int $trialDays = null, array $meteredPrices = []): string
    {
        $this->calls[] = ['checkoutUrl', $organization->id, [$price, $quantity]];
        $this->meteredPrices[] = $meteredPrices;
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

    public function reportUsage(Organization $organization, string $eventName, int $quantity, string $identifier, CarbonInterface $at): void
    {
        $this->usage[] = ['eventName' => $eventName, 'quantity' => $quantity, 'identifier' => $identifier, 'at' => $at->toIso8601String()];

        throw_if($this->failAfterSend, RuntimeException::class, 'The call reached Stripe, the answer did not come back.');
    }

    public function createCreditInvoice(Organization $organization, array $metadata, string $key): ?string
    {
        $this->calls[] = ['createCreditInvoice', $organization->id, [$metadata, $key]];

        $this->crash($this->createFails);
        $this->meanwhile($this->duringCreate);

        return $this->creditInvoiceId;
    }

    public function finalizeCreditInvoice(Organization $organization, string $invoiceId, string $price, string $key): void
    {
        $this->calls[] = ['finalizeCreditInvoice', $organization->id, [$invoiceId, $price, $key]];

        $this->crash($this->finalizeFails);
    }

    public function payInvoice(Organization $organization, string $invoiceId, string $key): AutoTopUpCharge
    {
        $this->calls[] = ['payInvoice', $organization->id, [$invoiceId, $key]];

        $this->crash($this->payFails);
        $this->meanwhile($this->duringPay);

        if ($this->charge === AutoTopUpCharge::Paid) {
            $this->collected($invoiceId);
        }

        return $this->charge;
    }

    public function voidInvoice(Organization $organization, string $invoiceId, string $key): bool
    {
        $this->calls[] = ['voidInvoice', $organization->id, [$invoiceId, $key]];

        $this->meanwhile($this->duringVoid);

        if (! $this->voided) {
            $this->collected($invoiceId);
        }

        return ! in_array($invoiceId, $this->paidInvoices, true);
    }

    /**
     * @return list<string>
     */
    public function methods(): array
    {
        return array_column($this->calls, 0);
    }

    private function collected(string $invoiceId): void
    {
        $this->paidInvoices = array_values(array_unique([...$this->paidInvoices, $invoiceId]));
    }

    private function meanwhile(?Closure &$callback): void
    {
        if ($callback instanceof Closure) {
            $once = $callback;
            $callback = null;

            $once();
        }
    }

    private function crash(?Throwable &$failure): void
    {
        if ($failure instanceof Throwable) {
            $throwable = $failure;
            $failure = null;

            throw $throwable;
        }
    }
}
