import { Link, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { PublicShell } from '@/components/public-shell';
import { Seo } from '@/components/seo';
import { Badge } from '@/components/ui/badge';
import { Money } from '@/components/value/money';
import { useTranslate } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { dashboard, register } from '@/routes';
import { show as showBilling } from '@/routes/organization-billing';
import type { BillingPricingPlan } from '@/types';

type Interval = 'monthly' | 'yearly';

const MICROS_PER_UNIT = 1_000_000;

function amountFor(plan: BillingPricingPlan, interval: Interval) {
    return interval === 'monthly'
        ? plan.monthlyAmountMicros
        : plan.yearlyAmountMicros;
}

/**
 * The public price list. Every figure comes from the server's plan catalog;
 * the toggle only chooses which of the two amounts to show.
 */
export default function Pricing({
    plans,
    currency,
}: {
    plans: BillingPricingPlan[];
    currency: string;
}) {
    const t = useTranslate();
    const { auth, organization, locale } = usePage().props;

    const offered = (['monthly', 'yearly'] as const).filter((interval) =>
        plans.some((plan) => plan.intervals.includes(interval)),
    );
    const [interval, setInterval] = useState<Interval>(offered[0] ?? 'monthly');

    const cta = !auth.user
        ? { href: register(), label: t('billing.pricing.cta_register') }
        : organization?.billing_enabled === true
          ? { href: showBilling(), label: t('billing.pricing.cta_billing') }
          : { href: dashboard(), label: t('billing.pricing.cta_dashboard') };

    return (
        <PublicShell width="wide">
            <Seo
                title={t('billing.pricing.title')}
                description={t('billing.pricing.description')}
            />
            <h1 className="mb-2 text-2xl font-semibold tracking-tight">
                {t('billing.pricing.title')}
            </h1>
            <p className="mb-8 text-muted-foreground">
                {t('billing.pricing.description')}
            </p>

            {offered.length > 1 && (
                <fieldset className="mb-8 flex flex-wrap items-center gap-4">
                    <legend className="sr-only">
                        {t('billing.pricing.interval_label')}
                    </legend>
                    {offered.map((option) => (
                        <label
                            key={option}
                            className={cn(
                                'flex cursor-pointer items-center gap-2 rounded-md border border-border px-3 py-1.5 text-sm has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-ring',
                                interval === option &&
                                    'border-primary bg-accent',
                            )}
                        >
                            <input
                                type="radio"
                                name="interval"
                                value={option}
                                checked={interval === option}
                                onChange={() => setInterval(option)}
                                className="accent-primary"
                            />
                            {t(`billing.${option}`)}
                        </label>
                    ))}
                </fieldset>
            )}

            <div
                className="grid gap-6 md:grid-cols-2"
                data-test="pricing-plans"
            >
                {plans.map((plan) => {
                    const amount = amountFor(plan, interval);
                    const buyable = plan.intervals.length > 0;
                    const available =
                        !buyable || plan.intervals.includes(interval);

                    return (
                        <section
                            key={plan.key}
                            aria-labelledby={`plan-${plan.key}`}
                            className="flex flex-col gap-4 rounded-xl border border-border p-6"
                            data-test={`pricing-plan-${plan.key}`}
                        >
                            <div className="flex items-center gap-2">
                                <h2
                                    id={`plan-${plan.key}`}
                                    className="text-lg font-semibold"
                                >
                                    {plan.name}
                                </h2>
                                {plan.trialDays !== null && (
                                    <Badge variant="secondary">
                                        {t('billing.trial_days').replace(
                                            ':days',
                                            String(plan.trialDays),
                                        )}
                                    </Badge>
                                )}
                            </div>

                            <div className="text-2xl font-semibold">
                                {!available ? (
                                    <span className="text-sm font-normal text-muted-foreground">
                                        {t('billing.pricing.not_offered')}
                                    </span>
                                ) : amount === null ? (
                                    <span className="text-sm font-normal text-muted-foreground">
                                        {t('billing.pricing.price_at_checkout')}
                                    </span>
                                ) : amount === 0 ? (
                                    t('billing.pricing.free')
                                ) : (
                                    <>
                                        <Money
                                            amount={amount / MICROS_PER_UNIT}
                                            currency={currency}
                                            locale={locale}
                                        />
                                        <span className="ml-2 text-sm font-normal text-muted-foreground">
                                            {t(
                                                `billing.pricing.per_member_${interval}`,
                                            )}
                                        </span>
                                    </>
                                )}
                            </div>

                            <p className="text-sm text-muted-foreground">
                                {plan.maxSeats === null
                                    ? t('billing.pricing.unlimited_seats')
                                    : t('billing.pricing.max_seats').replace(
                                          ':max',
                                          String(plan.maxSeats),
                                      )}
                            </p>

                            {plan.meteredIntervals.includes(interval) && (
                                <p
                                    className="text-sm text-muted-foreground"
                                    data-test={`pricing-metered-${plan.key}`}
                                >
                                    {t('billing.usage.pricing_note')}
                                </p>
                            )}

                            <div>
                                <h3 className="mb-2 text-sm font-medium">
                                    {t('billing.pricing.includes')}
                                </h3>
                                <ul className="list-disc space-y-1 pl-5 text-sm">
                                    {plan.features.length === 0 ? (
                                        <li>
                                            {t('billing.pricing.no_features')}
                                        </li>
                                    ) : (
                                        plan.features.map((feature) => (
                                            <li key={feature}>
                                                {t(
                                                    `billing.pricing.features.${feature}`,
                                                )}
                                            </li>
                                        ))
                                    )}
                                </ul>
                            </div>

                            <Link
                                href={cta.href}
                                className="mt-auto inline-flex w-fit rounded-md border border-border px-4 py-2 text-sm font-medium hover:bg-accent"
                            >
                                {cta.label}
                            </Link>
                        </section>
                    );
                })}
            </div>
        </PublicShell>
    );
}
