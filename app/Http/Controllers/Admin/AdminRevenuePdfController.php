<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Actions\SummarizeRevenue;
use App\Data\BillingRevenueData;
use App\Data\BillingRevenuePointData;
use App\Models\Activity;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Number;
use Spatie\LaravelPdf\Facades\Pdf;

/**
 * The revenue figures and the monthly movement as a PDF download, rendered by
 * the pure-PHP dompdf driver: tables only, no charts. A 404 while billing is off.
 */
final readonly class AdminRevenuePdfController
{
    private const int MICROS_PER_UNIT = 1_000_000;

    private const int MONTHS = 12;

    public function __invoke(Request $request, #[CurrentUser] User $user, SummarizeRevenue $summary): Response
    {
        abort_unless(config()->boolean('billing.enabled'), 404);

        Activity::query()->create([
            'organization_id' => null,
            'log_name' => 'admin',
            'description' => 'exported admin revenue for platform',
            'event' => 'exported',
            'causer_type' => $user->getMorphClass(),
            'causer_id' => $user->id,
        ]);

        $revenue = $summary->current();
        $months = array_slice(array_reverse($summary->monthly($summary->snapshots())), 0, self::MONTHS);

        return Pdf::view('pdf.revenue', [
            'generatedOn' => today()->format('Y-m-d'),
            'figures' => $this->figures($revenue),
            'months' => array_map(fn (BillingRevenuePointData $point): array => [
                'month' => $point->label,
                'mrr' => $this->money($point->mrrMicros, $revenue->currency),
                'new' => $this->money($point->newMicros, $revenue->currency),
                'expansion' => $this->money($point->expansionMicros, $revenue->currency),
                'contraction' => $this->money($point->contractionMicros, $revenue->currency),
                'churned' => $this->money($point->churnedMicros, $revenue->currency),
            ], $months),
        ])
            ->format('a4')
            ->margins(15, 15, 15, 15)
            ->name('revenue-'.today()->format('Y-m-d').'.pdf')
            ->download()
            ->toResponse($request);
    }

    /**
     * @return list<array{label: string, value: string}>
     */
    private function figures(BillingRevenueData $revenue): array
    {
        return [
            ['label' => __('ui.billing.revenue.mrr'), 'value' => $this->money($revenue->mrrMicros, $revenue->currency)],
            ['label' => __('ui.billing.revenue.paying'), 'value' => (string) $revenue->payingSubscriptions],
            ['label' => __('ui.billing.revenue.trialing'), 'value' => (string) $revenue->trialingSubscriptions],
            ['label' => __('ui.billing.revenue.unpriced'), 'value' => (string) $revenue->unpricedSubscriptions],
            ['label' => __('ui.billing.revenue.customer_churn'), 'value' => $this->percent($revenue->customerChurnRate)],
            ['label' => __('ui.billing.revenue.revenue_churn'), 'value' => $this->percent($revenue->revenueChurnRate)],
        ];
    }

    private function money(int $micros, string $currency): string
    {
        return (string) Number::currency($micros / self::MICROS_PER_UNIT, $currency);
    }

    private function percent(?float $rate): string
    {
        return $rate === null
            ? __('ui.billing.revenue.not_enough_history')
            : sprintf('%.1f%%', $rate * 100);
    }
}
