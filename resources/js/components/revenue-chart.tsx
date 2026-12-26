import {
    Area,
    AreaChart,
    Bar,
    BarChart,
    CartesianGrid,
    XAxis,
    YAxis,
} from 'recharts';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import {
    type ChartConfig,
    ChartContainer,
    ChartTooltip,
    ChartTooltipContent,
} from '@/components/ui/chart';
import { Skeleton } from '@/components/ui/skeleton';
import { useTranslate } from '@/lib/i18n';
import { transitionStyle } from '@/lib/motion';
import type { BillingRevenuePoint } from '@/types';

const MICROS_PER_UNIT = 1_000_000;

const animationDuration = () =>
    Number.parseInt(String(transitionStyle('rise').transitionDuration), 10);

function units(micros: number) {
    return micros / MICROS_PER_UNIT;
}

function formatMoney(value: number, currency: string, locale?: string) {
    return new Intl.NumberFormat(locale, {
        style: 'currency',
        currency,
    }).format(value);
}

function ChartCard({
    testId,
    title,
    summary,
    points,
    children,
}: {
    testId: string;
    title: string;
    summary: string;
    points?: BillingRevenuePoint[];
    children: React.ReactNode;
}) {
    const t = useTranslate();

    return (
        <Card data-test={testId}>
            <CardHeader>
                <CardTitle>{title}</CardTitle>
                <CardDescription>
                    {t('billing.revenue.description')}
                </CardDescription>
            </CardHeader>
            <CardContent>
                {points === undefined ? (
                    <Skeleton
                        data-test={`${testId}-skeleton`}
                        className="aspect-[3/1] min-h-48 w-full"
                    />
                ) : points.length === 0 ? (
                    <p className="py-12 text-center text-sm text-muted-foreground">
                        {t('billing.revenue.empty')}
                    </p>
                ) : (
                    <>
                        <p className="sr-only">{summary}</p>
                        {children}
                    </>
                )}
            </CardContent>
        </Card>
    );
}

/**
 * MRR per day, drawn from a deferred prop: `points` is undefined until the
 * request answers, and the skeleton holds the chart's place.
 */
export function MrrChart({
    points,
    currency,
    locale,
}: {
    points?: BillingRevenuePoint[];
    currency: string;
    locale?: string;
}) {
    const t = useTranslate();
    const config = {
        mrr: { label: t('billing.revenue.series.mrr') },
    } satisfies ChartConfig;
    const data = (points ?? []).map((point) => ({
        label: point.label,
        mrr: units(point.mrrMicros),
    }));
    const latest = points?.at(-1);

    return (
        <ChartCard
            testId="mrr-chart"
            title={t('billing.revenue.mrr_chart_title')}
            summary={t('billing.revenue.mrr_chart_summary')
                .replace(':days', String(points?.length ?? 0))
                .replace(
                    ':current',
                    formatMoney(
                        units(latest?.mrrMicros ?? 0),
                        currency,
                        locale,
                    ),
                )}
            points={points}
        >
            <ChartContainer
                config={config}
                className="aspect-[3/1] min-h-48 w-full"
                aria-hidden="true"
            >
                <AreaChart data={data} accessibilityLayer={false}>
                    <CartesianGrid vertical={false} />
                    <XAxis
                        dataKey="label"
                        tickLine={false}
                        axisLine={false}
                        tickMargin={8}
                        minTickGap={32}
                    />
                    <YAxis tickLine={false} axisLine={false} width={56} />
                    <ChartTooltip content={<ChartTooltipContent />} />
                    <Area
                        dataKey="mrr"
                        type="monotone"
                        stroke="var(--color-chart-1)"
                        fill="var(--color-chart-1)"
                        fillOpacity={0.2}
                        animationDuration={animationDuration()}
                    />
                </AreaChart>
            </ChartContainer>
        </ChartCard>
    );
}

/**
 * New, expansion, contraction and churned MRR per month, grouped on the server.
 */
export function MovementChart({ points }: { points?: BillingRevenuePoint[] }) {
    const t = useTranslate();
    const config = {
        new: { label: t('billing.revenue.series.new') },
        expansion: { label: t('billing.revenue.series.expansion') },
        contraction: { label: t('billing.revenue.series.contraction') },
        churned: { label: t('billing.revenue.series.churned') },
    } satisfies ChartConfig;
    const data = (points ?? []).map((point) => ({
        label: point.label,
        new: units(point.newMicros),
        expansion: units(point.expansionMicros),
        contraction: -units(point.contractionMicros),
        churned: -units(point.churnedMicros),
    }));

    return (
        <ChartCard
            testId="movement-chart"
            title={t('billing.revenue.movement_chart_title')}
            summary={t('billing.revenue.movement_chart_summary').replace(
                ':months',
                String(points?.length ?? 0),
            )}
            points={points}
        >
            <ChartContainer
                config={config}
                className="aspect-[3/1] min-h-48 w-full"
                aria-hidden="true"
            >
                <BarChart data={data} accessibilityLayer={false}>
                    <CartesianGrid vertical={false} />
                    <XAxis
                        dataKey="label"
                        tickLine={false}
                        axisLine={false}
                        tickMargin={8}
                    />
                    <YAxis tickLine={false} axisLine={false} width={56} />
                    <ChartTooltip content={<ChartTooltipContent />} />
                    {(
                        [
                            ['new', 'var(--color-chart-1)'],
                            ['expansion', 'var(--color-chart-2)'],
                            ['contraction', 'var(--color-chart-4)'],
                            ['churned', 'var(--color-chart-5)'],
                        ] as const
                    ).map(([key, fill]) => (
                        <Bar
                            key={key}
                            dataKey={key}
                            stackId="movement"
                            fill={fill}
                            animationDuration={animationDuration()}
                        />
                    ))}
                </BarChart>
            </ChartContainer>
        </ChartCard>
    );
}
