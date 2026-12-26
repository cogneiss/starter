import { Link } from '@inertiajs/react';
import { useTranslate } from '@/lib/i18n';
import { show } from '@/routes/legal';

/**
 * Shown where a first sign-in with a provider can create an account, since
 * that path has no form to tick.
 */
export function LegalNotice() {
    const t = useTranslate();

    return (
        <p
            className="text-center text-xs text-muted-foreground"
            data-test="legal-notice"
        >
            {t('legal.social_notice_before')}{' '}
            <Link href={show('terms')} className="underline underline-offset-4">
                {t('legal.terms')}
            </Link>{' '}
            {t('legal.social_notice_middle')}{' '}
            <Link
                href={show('privacy')}
                className="underline underline-offset-4"
            >
                {t('legal.privacy')}
            </Link>
            {t('legal.social_notice_after') !== '' &&
                ` ${t('legal.social_notice_after')}`}
            .
        </p>
    );
}
