import { Head } from '@inertiajs/react';
import Heading from '@/components/heading';
import { MovementChart, MrrChart } from '@/components/revenue-chart';
import { buttonVariants } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Money } from '@/components/value/money';
import AppLayout from '@/layouts/app-layout';
import { useTranslate } from '@/lib/i18n';
import { index, revenue as revenueRoute, revenuePdf } from '@/routes/admin';
import type {
    BillingRevenue,
    BillingRevenuePoint,
    BreadcrumbItem,
} from '@/types';

const MICROS_PER_UNIT = 1_000_000;

type Props = {
    revenue: BillingRevenue;
    daily?: BillingRevenuePoint[];
    monthly?: BillingRevenuePoint[];
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Admin', href: index() },
    { title: 'Revenue', href: revenueRoute() },
];

function Figure({
    label,
    hint,
    children,
    testId,
}: {
    label: string;
    hint?: string;
    children: React.ReactNode;
    testId: string;
}) {
    return (
        <Card data-test={testId}>
            <CardHeader>
                <CardDescription>{label}</CardDescription>
                <CardTitle className="text-2xl">{children}</CardTitle>
            </CardHeader>
            {hint !== undefined && (
                <CardContent className="text-xs text-muted-foreground">
                    {hint}
                </CardContent>
            )}
        </Card>
    );
}

export default function Revenue({ revenue, daily, monthly }: Props) {
    const t = useTranslate();
    const percent = (rate: number | null) =>
        rate === null ? (
            <span className="text-base font-normal text-muted-foreground">
                {t('billing.revenue.not_enough_history')}
            </span>
        ) : (
            `${(rate * 100).toFixed(1)}%`
        );

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('billing.revenue.title')} />

            <div className="space-y-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title={t('billing.revenue.title')}
                        description={t('billing.revenue.description')}
                    />
                    <a
                        href={revenuePdf.url()}
                        className={buttonVariants({ variant: 'outline' })}
                        data-test="revenue-pdf"
                    >
                        {t('billing.revenue.download_pdf')}
                    </a>
                </div>

                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <Figure
                        label={t('billing.revenue.mrr')}
                        testId="revenue-mrr"
                    >
                        <Money
                            amount={revenue.mrrMicros / MICROS_PER_UNIT}
                            currency={revenue.currency}
                        />
                    </Figure>
                    <Figure
                        label={t('billing.revenue.paying')}
                        testId="revenue-paying"
                    >
                        {revenue.payingSubscriptions}
                    </Figure>
                    <Figure
                        label={t('billing.revenue.trialing')}
                        testId="revenue-trialing"
                    >
                        {revenue.trialingSubscriptions}
                    </Figure>
                    <Figure
                        label={t('billing.revenue.unpriced')}
                        hint={t('billing.revenue.unpriced_hint')}
                        testId="revenue-unpriced"
                    >
                        {revenue.unpricedSubscriptions}
                    </Figure>
                    <Figure
                        label={t('billing.revenue.customer_churn')}
                        testId="revenue-customer-churn"
                    >
                        {percent(revenue.customerChurnRate)}
                    </Figure>
                    <Figure
                        label={t('billing.revenue.revenue_churn')}
                        testId="revenue-revenue-churn"
                    >
                        {percent(revenue.revenueChurnRate)}
                    </Figure>
                </div>

                <MrrChart points={daily} currency={revenue.currency} />
                <MovementChart points={monthly} />

                <section
                    aria-labelledby="revenue-definitions"
                    className="space-y-2 text-sm text-muted-foreground"
                >
                    <h2
                        id="revenue-definitions"
                        className="font-medium text-foreground"
                    >
                        {t('billing.revenue.definitions_title')}
                    </h2>
                    <p>{t('billing.revenue.definition_mrr')}</p>
                    <p>{t('billing.revenue.definition_excluded')}</p>
                    <p>{t('billing.revenue.definition_churn')}</p>
                    <p>{t('billing.revenue.definition_movement')}</p>
                </section>
            </div>
        </AppLayout>
    );
}
