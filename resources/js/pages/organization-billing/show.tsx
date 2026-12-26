import { Head, router, useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import AutoTopUpCard from '@/components/auto-top-up-card';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import SettingsLayout from '@/layouts/settings/layout';
import { useTranslate } from '@/lib/i18n';
import {
    checkout,
    creditPack,
    portal,
    show,
} from '@/routes/organization-billing';
import type {
    BillingAutoTopUp,
    BillingCreditPack,
    BillingPlan,
    BillingSummary,
    BreadcrumbItem,
} from '@/types';

const intervals = ['monthly', 'yearly'] as const;

type Interval = (typeof intervals)[number];

function CheckoutForm({ plans }: { plans: BillingPlan[] }) {
    const t = useTranslate();

    const form = useForm('post', checkout().url, {
        plan: plans[0]?.key ?? '',
        interval: 'monthly' as Interval,
    });

    const chosen = plans.find((plan) => plan.key === form.data.plan);

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.submit();
    };

    return (
        <form
            onSubmit={submit}
            className="space-y-6"
            data-test="billing-checkout-form"
        >
            <Heading variant="small" title={t('billing.choose')} />

            <div className="grid gap-2">
                <Label htmlFor="plan">{t('billing.plan_label')}</Label>

                <select
                    id="plan"
                    name="plan"
                    value={form.data.plan}
                    onChange={(event) =>
                        form.setData('plan', event.target.value)
                    }
                    className="h-9 rounded-md border bg-background px-3 text-sm"
                >
                    {plans.map((plan) => (
                        <option key={plan.key} value={plan.key}>
                            {plan.name}
                        </option>
                    ))}
                </select>

                {chosen?.meteredIntervals.includes(form.data.interval) && (
                    <p
                        className="text-sm text-muted-foreground"
                        data-test="billing-metered-note"
                    >
                        {t('billing.usage.checkout_note')}
                    </p>
                )}

                {chosen?.trialEligible && (
                    <p
                        className="text-sm text-muted-foreground"
                        data-test="billing-trial-days"
                    >
                        {t('billing.trial_days').replace(
                            ':days',
                            String(chosen.trialDays),
                        )}
                    </p>
                )}

                <InputError message={form.errors.plan} />
            </div>

            <div className="grid gap-2">
                <Label htmlFor="interval">{t('billing.interval_label')}</Label>

                <select
                    id="interval"
                    name="interval"
                    value={form.data.interval}
                    onChange={(event) =>
                        form.setData(
                            'interval',
                            intervals.find(
                                (interval) => interval === event.target.value,
                            ) ?? 'monthly',
                        )
                    }
                    className="h-9 rounded-md border bg-background px-3 text-sm"
                >
                    {intervals
                        .filter((interval) =>
                            chosen?.intervals.includes(interval),
                        )
                        .map((interval) => (
                            <option key={interval} value={interval}>
                                {t(`billing.${interval}`)}
                            </option>
                        ))}
                </select>

                <InputError message={form.errors.interval} />
            </div>

            <Button
                type="submit"
                disabled={form.processing}
                data-test="billing-checkout-button"
            >
                {t('billing.checkout')}
            </Button>
        </form>
    );
}

const money = (micros: number) =>
    `$${(micros / 1_000_000).toLocaleString(undefined, {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    })}`;

function CreditsCard({
    balanceMicros,
    packs,
}: {
    balanceMicros: number;
    packs: BillingCreditPack[];
}) {
    const t = useTranslate();

    return (
        <div className="space-y-4" data-test="billing-credits">
            <Heading
                variant="small"
                title={t('billing.credits.title')}
                description={t('billing.credits.description')}
            />

            <dl className="rounded-md border p-4 text-sm">
                <div className="flex items-center justify-between gap-3">
                    <dt className="text-muted-foreground">
                        {t('billing.credits.balance')}
                    </dt>
                    <dd
                        className="font-medium"
                        data-test="billing-credit-balance"
                    >
                        {money(balanceMicros)}
                    </dd>
                </div>
            </dl>

            {packs.length > 0 && (
                <div className="space-y-2">
                    <p className="text-sm text-muted-foreground">
                        {t('billing.credits.buy_hint')}
                    </p>

                    <div className="flex flex-wrap gap-2">
                        {packs.map((pack) => (
                            <Button
                                key={pack.key}
                                variant="outline"
                                onClick={() =>
                                    router.post(creditPack().url, {
                                        pack: pack.key,
                                    })
                                }
                                data-test={`billing-pack-${pack.key}`}
                            >
                                {t('billing.credits.buy').replace(
                                    ':name',
                                    pack.name,
                                )}
                            </Button>
                        ))}
                    </div>
                </div>
            )}
        </div>
    );
}

export default function OrganizationBillingShow({
    summary,
    plans,
    creditPacks,
    autoTopUp,
}: {
    summary: BillingSummary;
    plans: BillingPlan[];
    creditPacks: BillingCreditPack[];
    autoTopUp: BillingAutoTopUp | null;
}) {
    const t = useTranslate();
    const { errors } = usePage().props;

    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('billing.title'), href: show().url },
    ];

    const seats =
        summary.seatsMax === null
            ? t('billing.seats_value')
            : t('billing.seats_value_max');

    const details: [string, string][] = [
        [t('billing.plan'), summary.planName],
        [
            t('billing.status'),
            t(`billing.statuses.${summary.status ?? 'none'}`),
        ],
        [
            t('billing.seats'),
            seats
                .replace(':used', String(summary.seatsUsed))
                .replace(':included', String(summary.seatsIncluded))
                .replace(':max', String(summary.seatsMax)),
        ],
        [
            t('billing.card'),
            summary.cardBrand === null || summary.cardLastFour === null
                ? t('billing.no_card')
                : t('billing.card_value')
                      .replace(':brand', summary.cardBrand)
                      .replace(':last_four', summary.cardLastFour),
        ],
    ];

    if (summary.endsAt !== null) {
        details.push([
            t('billing.ends_at'),
            new Date(summary.endsAt).toLocaleDateString(),
        ]);
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('billing.title')} />

            <h1 className="sr-only">{t('billing.title')}</h1>

            <SettingsLayout>
                <div className="space-y-6">
                    <Heading
                        variant="small"
                        title={t('billing.title')}
                        description={t('billing.description')}
                    />

                    <dl
                        className="space-y-2 rounded-md border p-4 text-sm"
                        data-test="billing-summary"
                    >
                        {details.map(([label, value]) => (
                            <div
                                key={label}
                                className="flex items-center justify-between gap-3"
                            >
                                <dt className="text-muted-foreground">
                                    {label}
                                </dt>
                                <dd className="font-medium">{value}</dd>
                            </div>
                        ))}
                    </dl>

                    {summary.onTrial && summary.trialEndsAt !== null && (
                        <Badge variant="secondary">
                            {t('billing.trial_badge').replace(
                                ':date',
                                new Date(
                                    summary.trialEndsAt,
                                ).toLocaleDateString(),
                            )}
                        </Badge>
                    )}

                    {summary.onGracePeriod && (
                        <Badge variant="secondary">{t('billing.grace')}</Badge>
                    )}

                    {summary.pastDue && (
                        <Badge variant="destructive">
                            {t('billing.past_due')}
                        </Badge>
                    )}

                    <InputError message={errors.portal} />

                    {summary.hasOpenSubscription ? (
                        <div className="space-y-2">
                            <p className="text-sm text-muted-foreground">
                                {t('billing.portal_hint')}
                            </p>

                            {summary.metered && (
                                <p
                                    className="text-sm text-muted-foreground"
                                    data-test="billing-metered-portal-note"
                                >
                                    {t('billing.usage.portal_note')}
                                </p>
                            )}

                            <Button
                                onClick={() => router.post(portal().url)}
                                data-test="billing-portal-button"
                            >
                                {t('billing.portal')}
                            </Button>
                        </div>
                    ) : (
                        plans.length > 0 && <CheckoutForm plans={plans} />
                    )}

                    <CreditsCard
                        balanceMicros={summary.creditBalanceMicros}
                        packs={creditPacks}
                    />

                    {autoTopUp !== null && (
                        <AutoTopUpCard
                            autoTopUp={autoTopUp}
                            packs={creditPacks}
                        />
                    )}
                </div>
            </SettingsLayout>
        </AppLayout>
    );
}
