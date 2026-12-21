<?php

declare(strict_types=1);

namespace Tests\Support;

/**
 * Signed Stripe event bodies built offline, the way Stripe sends them.
 */
final class StripePayloads
{
    public const string SECRET = 'whsec_test_secret';

    /**
     * @param  array<string, mixed>  $object
     * @return array<string, mixed>
     */
    public static function event(string $type, array $object, ?string $id = null): array
    {
        return [
            'id' => $id ?? 'evt_'.bin2hex(random_bytes(8)),
            'object' => 'event',
            'type' => $type,
            'data' => ['object' => $object],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function subscription(string $customer, string $id = 'sub_test_1', string $price = 'price_pro', int $quantity = 3, string $status = 'active'): array
    {
        return [
            'id' => $id,
            'object' => 'subscription',
            'customer' => $customer,
            'status' => $status,
            'metadata' => [],
            'cancel_at_period_end' => false,
            'items' => ['data' => [[
                'id' => 'si_'.$id,
                'quantity' => $quantity,
                'price' => ['id' => $price, 'product' => 'prod_test'],
            ]]],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function invoice(string $customer, string $id = 'in_test_1', string $price = 'price_pro', string $billingReason = 'subscription_cycle', int $quantity = 3, ?bool $proration = null, int $amount = 0): array
    {
        return [
            'id' => $id,
            'object' => 'invoice',
            'customer' => $customer,
            'billing_reason' => $billingReason,
            'lines' => ['data' => [[
                'id' => 'il_'.$id,
                'quantity' => $quantity,
                ...($proration === null ? [] : ['proration' => $proration, 'amount' => $amount]),
                'price' => ['id' => $price, 'product' => 'prod_test'],
            ]]],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function checkoutSession(string $customer, string $id = 'cs_test_1', ?string $pack = 'small', string $mode = 'payment', string $paymentStatus = 'paid'): array
    {
        return [
            'id' => $id,
            'object' => 'checkout.session',
            'customer' => $customer,
            'mode' => $mode,
            'payment_status' => $paymentStatus,
            'status' => 'complete',
            'metadata' => $pack === null ? [] : ['credit_pack' => $pack],
        ];
    }

    /**
     * @param  array<string, mixed>  $event
     * @return array<string, string>
     */
    public static function headers(array $event, ?string $secret = null, ?int $timestamp = null): array
    {
        $body = json_encode($event, JSON_THROW_ON_ERROR);
        $timestamp ??= time();

        return [
            'Stripe-Signature' => 't='.$timestamp.',v1='.hash_hmac('sha256', $timestamp.'.'.$body, $secret ?? self::SECRET),
            'Content-Type' => 'application/json',
        ];
    }
}
