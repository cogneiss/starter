<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Billing\PlanCatalog;
use App\Models\Activity;
use App\Models\Organization;
use App\Support\OrganizationContext;
use Illuminate\Support\Facades\Cache;
use Laravel\Cashier\Events\WebhookHandled;

/**
 * One audit entry per handled billing event, on the organization the webhook
 * ran as. The entry holds the event type, price id, status and quantity and
 * nothing else: never the payload, never card data. The cached plan and standing are
 * forgotten so the next read sees the new subscription.
 */
final readonly class RecordBillingEvent
{
    /** @var list<string> */
    private const array AUDITED = [
        'customer.subscription.created',
        'customer.subscription.updated',
        'customer.subscription.deleted',
        'customer.subscription.trial_will_end',
        'invoice.payment_failed',
        'invoice.payment_succeeded',
        'checkout.session.completed',
        'checkout.session.async_payment_succeeded',
    ];

    public function __construct(private OrganizationContext $context, private PlanCatalog $catalog) {}

    public function handle(WebhookHandled $event): void
    {
        $type = data_get($event->payload, 'type');
        $organization = $this->context->get();

        if (! $organization instanceof Organization || ! is_string($type) || ! in_array($type, self::AUDITED, true)) {
            return;
        }

        $payload = $event->payload;

        // The plan's line, not a usage line that happens to come first.
        $lines = data_get($payload, 'data.object.items.data', data_get($payload, 'data.object.lines.data'));
        $line = $this->catalog->planLineIn($lines) ?? data_get($lines, 0);

        Activity::query()->create([
            'organization_id' => $organization->id,
            'log_name' => 'audit',
            'description' => 'billing_event Organization',
            'subject_type' => $organization->getMorphClass(),
            'subject_id' => $organization->getKey(),
            'event' => 'billing_event',
            'properties' => ['after' => [
                'type' => $type,
                'price' => $this->catalog->priceOf($line),
                'status' => data_get($payload, 'data.object.status'),
                'quantity' => data_get($line, 'quantity'),
            ]],
        ]);

        Cache::forget($organization->cacheKey('plan'));
        Cache::forget($organization->cacheKey('standing'));
    }
}
