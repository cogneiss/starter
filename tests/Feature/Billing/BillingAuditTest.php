<?php

declare(strict_types=1);

use App\Listeners\RecordBillingEvent;
use App\Models\Activity;
use App\Models\Organization;
use App\Support\OrganizationContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Laravel\Cashier\Events\WebhookHandled;
use Tests\Support\StripePayloads;

/**
 * @param  array<string, mixed>  $object
 * @return Collection<int, Activity>
 */
function billingEntries(Organization $organization): Collection
{
    return Activity::withoutOrganizationScope()
        ->where('organization_id', $organization->id)
        ->where('event', 'billing_event')
        ->get();
}

/**
 * @param  array<string, mixed>  $object
 */
function handleBilling(Organization $organization, string $type, array $object): void
{
    OrganizationContext::run($organization, fn () => resolve(RecordBillingEvent::class)->handle(
        new WebhookHandled(StripePayloads::event($type, $object)),
    ));
}

it('writes one entry with the type, price, status and quantity', function (): void {
    $organization = Organization::factory()->create();

    handleBilling($organization, 'customer.subscription.updated', StripePayloads::subscription('cus_x', quantity: 4));

    $entries = billingEntries($organization);

    expect($entries)->toHaveCount(1)
        ->and($entries->first()?->log_name)->toBe('audit')
        ->and($entries->first()?->properties->all())->toBe(['after' => [
            'type' => 'customer.subscription.updated',
            'price' => 'price_pro',
            'status' => 'active',
            'quantity' => 4,
        ]]);
});

it('reads the price from an invoice line and keeps card data and the payload out', function (): void {
    $organization = Organization::factory()->create();

    handleBilling($organization, 'invoice.payment_failed', [
        'id' => 'in_1',
        'customer' => 'cus_x',
        'status' => 'open',
        'payment_method_details' => ['card' => ['last4' => '4242']],
        'customer_email' => 'owner@example.test',
        'lines' => ['data' => [['quantity' => 2, 'pricing' => ['price_details' => ['price' => 'price_line']]]]],
    ]);

    $stored = json_encode(billingEntries($organization)->first()?->getAttributes(), JSON_THROW_ON_ERROR);

    expect($stored)->toContain('price_line')
        ->and($stored)->not->toContain('4242')
        ->and($stored)->not->toContain('owner@example.test')
        ->and($stored)->not->toContain('cus_x');
});

it('forgets the cached plan', function (): void {
    $organization = Organization::factory()->create();
    Cache::put($organization->cacheKey('plan'), 'pro', 60);

    handleBilling($organization, 'invoice.payment_succeeded', ['id' => 'in_2', 'status' => 'paid']);

    expect(Cache::has($organization->cacheKey('plan')))->toBeFalse();
});

it('tolerates an object that is not an array and an event with no price', function (): void {
    $organization = Organization::factory()->create();

    handleBilling($organization, 'invoice.payment_succeeded', []);
    OrganizationContext::run($organization, fn () => resolve(RecordBillingEvent::class)->handle(
        new WebhookHandled(['type' => 'invoice.payment_succeeded', 'data' => ['object' => 'nope']]),
    ));

    expect(billingEntries($organization))->toHaveCount(2)
        ->and(billingEntries($organization)->first()?->properties->all())->toBe(['after' => ['type' => 'invoice.payment_succeeded', 'price' => null, 'status' => null, 'quantity' => null]]);
});

it('skips an event that is not audited and an event with no organization', function (): void {
    $organization = Organization::factory()->create();

    handleBilling($organization, 'customer.updated', ['id' => 'cus_x']);
    resolve(RecordBillingEvent::class)->handle(new WebhookHandled(StripePayloads::event('invoice.payment_failed', ['id' => 'in_3'])));
    resolve(RecordBillingEvent::class)->handle(new WebhookHandled(['data' => []]));

    expect(billingEntries($organization))->toHaveCount(0)
        ->and(Activity::withoutOrganizationScope()->where('event', 'billing_event')->count())->toBe(0);
});
