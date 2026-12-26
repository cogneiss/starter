import { Link, router, usePage } from '@inertiajs/react';
import { useEffect, useRef, useSyncExternalStore } from 'react';
import { Button } from '@/components/ui/button';
import {
    cookieSettingsOpen,
    openCookieSettings,
    subscribeCookieSettings,
    writeConsent,
    type ConsentChoice,
} from '@/lib/cookie-consent';
import { useTranslate } from '@/lib/i18n';
import { show } from '@/routes/legal';

/**
 * A banner fixed to the bottom while analytics is configured and the visitor
 * has not answered, or asked to answer again. Both buttons look the same, so
 * refusing is as easy as accepting. The shared prop is the one source of
 * truth: after a choice the page reloads it and the banner closes from it.
 */
export function CookieConsent() {
    const t = useTranslate();
    const { cookieConsent } = usePage().props;
    const reopened = useSyncExternalStore(
        subscribeCookieSettings,
        cookieSettingsOpen,
        () => false,
    );

    const region = useRef<HTMLElement>(null);
    const visible =
        cookieConsent.required && (cookieConsent.choice === null || reopened);

    // The banner is last in the document, so when a person asks to change their
    // answer it takes focus, and gives it back to where they were on close.
    useEffect(() => {
        if (!(visible && reopened)) {
            return;
        }

        const opener = document.activeElement;

        region.current?.focus();

        return () => {
            if (opener instanceof HTMLElement) {
                opener.focus();
            }
        };
    }, [visible, reopened]);

    if (!visible) {
        return null;
    }

    const choose = (choice: ConsentChoice) => {
        writeConsent(choice);
        router.reload({ only: ['cookieConsent'] });
    };

    return (
        <section
            ref={region}
            tabIndex={-1}
            aria-label={t('cookies.region')}
            data-test="cookie-consent"
            className="fixed inset-x-0 bottom-0 z-50 border-t border-border bg-background p-4 text-sm text-foreground outline-none"
        >
            <div className="mx-auto flex max-w-3xl flex-wrap items-center gap-x-4 gap-y-3">
                <div className="min-w-0 flex-1">
                    <p className="font-medium">{t('cookies.title')}</p>
                    <p className="text-muted-foreground">
                        {t('cookies.body')}{' '}
                        <Link
                            href={show('privacy')}
                            className="underline underline-offset-4"
                        >
                            {t('cookies.privacy_link')}
                        </Link>
                    </p>
                </div>
                <div className="flex gap-2">
                    <Button
                        variant="outline"
                        data-test="cookie-decline"
                        onClick={() => choose('denied')}
                    >
                        {t('cookies.decline')}
                    </Button>
                    <Button
                        variant="outline"
                        data-test="cookie-accept"
                        onClick={() => choose('granted')}
                    >
                        {t('cookies.accept')}
                    </Button>
                </div>
            </div>
        </section>
    );
}

/**
 * Opens the banner again so the answer can be changed. Renders nothing when
 * there is no banner to open.
 */
export function CookieSettingsButton({ className }: { className?: string }) {
    const t = useTranslate();
    const { cookieConsent } = usePage().props;

    if (!cookieConsent.required) {
        return null;
    }

    return (
        <button
            type="button"
            className={className}
            data-test="cookie-settings"
            onClick={openCookieSettings}
        >
            {t('cookies.settings')}
        </button>
    );
}
