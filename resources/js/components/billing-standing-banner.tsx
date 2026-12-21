import { Link, usePage } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { useTranslate } from '@/lib/i18n';
import { cn } from '@/lib/utils';

// Known limit: the billing page has no Wayfinder route yet (it ships with the
// billing settings page), so the link is a literal path. Switch to the
// generated helper when that route exists.
const BILLING_PATH = '/settings/billing';

export function BillingStandingBanner() {
    const standing = usePage().props.billing.standing;
    const t = useTranslate();

    if (standing === 'good') {
        return null;
    }

    return (
        <section aria-label={t('billing_standing.region')}>
            <div
                role="status"
                data-test="billing-standing-banner"
                data-standing={standing}
                className={cn(
                    'flex w-full items-center justify-center gap-3 border-b px-4 py-2 text-sm',
                    standing === 'restricted'
                        ? 'border-destructive bg-card text-destructive'
                        : 'bg-muted text-foreground',
                )}
            >
                <p>
                    {standing === 'restricted'
                        ? t('billing_standing.restricted_banner')
                        : t('billing_standing.grace')}
                </p>
                <Button
                    size="sm"
                    variant="outline"
                    render={<Link href={BILLING_PATH} />}
                >
                    {t('billing_standing.action')}
                </Button>
            </div>
        </section>
    );
}
