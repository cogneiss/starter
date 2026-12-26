import { Link, usePage } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { useTranslate } from '@/lib/i18n';
import { show as showTwoFactor } from '@/routes/two-factor';

export function TwoFactorDeadlineBanner() {
    const { twoFactorDeadline, organization, locale } = usePage().props;
    const t = useTranslate();

    if (twoFactorDeadline === null || organization === null) {
        return null;
    }

    const date = new Date(twoFactorDeadline).toLocaleDateString(locale, {
        dateStyle: 'long',
    });

    return (
        <section aria-label={t('two_factor_policy.banner_region')}>
            <div
                role="status"
                data-test="two-factor-deadline-banner"
                className="flex w-full items-center justify-center gap-3 border-b bg-muted px-4 py-2 text-sm text-foreground"
            >
                <p>
                    {t('two_factor_policy.banner')
                        .replace(':date', date)
                        .replace(':organization', organization.name)}
                </p>
                <Button
                    size="sm"
                    variant="outline"
                    render={<Link href={showTwoFactor()} />}
                >
                    {t('two_factor_policy.banner_action')}
                </Button>
            </div>
        </section>
    );
}
