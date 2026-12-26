import { Link, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import {
    CookieConsent,
    CookieSettingsButton,
} from '@/components/cookie-consent';
import { useTranslate } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { changelog, dashboard, home, login, pricing } from '@/routes';
import { index as blogIndex } from '@/routes/blog';
import { index as docsIndex } from '@/routes/docs';
import { index as featuresIndex } from '@/routes/features';
import { show as legalShow } from '@/routes/legal';

/**
 * Known limit: mirrors `config('site.repository_url')`; sharing it as an
 * Inertia prop would remove the copy but touches the shared-props middleware.
 */
export const repositoryUrl = 'https://github.com/cogneiss/starter';

type Width = 'prose' | 'wide';

const widths: Record<Width, string> = {
    prose: 'max-w-3xl',
    wide: 'max-w-6xl',
};

/**
 * The frame the public pages share: a nav, a readable column and a footer.
 */
export function PublicShell({
    children,
    width = 'prose',
}: {
    children: ReactNode;
    width?: Width;
}) {
    const t = useTranslate();
    const { auth } = usePage().props;
    const { billing } = usePage().props;
    const path = usePage().url.split('?')[0] ?? '';

    const links = [
        {
            href: featuresIndex(),
            label: t('site.features'),
            prefix: '/features',
        },
        { href: docsIndex(), label: t('site.docs'), prefix: '/docs' },
        { href: blogIndex(), label: t('site.blog'), prefix: '/blog' },
        { href: changelog(), label: t('site.changelog'), prefix: '/changelog' },
        ...(billing.enabled
            ? [
                  {
                      href: pricing(),
                      label: t('billing.pricing.nav'),
                      prefix: '/pricing',
                  },
              ]
            : []),
    ];

    const linkClass = (active: boolean) =>
        cn(
            'rounded-md px-2 py-1 hover:text-foreground',
            active ? 'text-foreground' : 'text-muted-foreground',
        );

    return (
        <div className="min-h-screen bg-background text-foreground">
            <header className="border-b border-border">
                <nav
                    aria-label={t('site.nav')}
                    className={cn(
                        'mx-auto flex flex-wrap items-center gap-x-2 gap-y-2 px-6 py-3 text-sm',
                        widths[width],
                    )}
                >
                    <Link
                        href={home()}
                        className="mr-4 font-mono font-medium"
                        aria-current={path === '/' ? 'page' : undefined}
                    >
                        {t('site.brand')}
                    </Link>
                    {links.map((link) => (
                        <Link
                            key={link.prefix}
                            href={link.href}
                            className={linkClass(
                                path === link.prefix ||
                                    path.startsWith(`${link.prefix}/`),
                            )}
                            aria-current={
                                path === link.prefix ? 'page' : undefined
                            }
                        >
                            {link.label}
                        </Link>
                    ))}
                    <a href={repositoryUrl} className={linkClass(false)}>
                        {t('site.github')}
                    </a>
                    <span className="ml-auto">
                        {auth.user ? (
                            <Link
                                href={dashboard()}
                                className={linkClass(true)}
                            >
                                {t('site.nav_dashboard')}
                            </Link>
                        ) : (
                            <Link href={login()} className={linkClass(true)}>
                                {t('site.nav_login')}
                            </Link>
                        )}
                    </span>
                </nav>
            </header>
            <main className={cn('mx-auto px-6 py-10', widths[width])}>
                {children}
            </main>
            <footer className="border-t border-border">
                <div
                    className={cn(
                        'mx-auto flex flex-wrap items-center gap-x-6 gap-y-2 px-6 py-6 text-sm text-muted-foreground',
                        widths[width],
                    )}
                >
                    <span className="font-mono">{t('site.brand')}</span>
                    <Link href={featuresIndex()} className="hover:underline">
                        {t('site.features')}
                    </Link>
                    <Link href={docsIndex()} className="hover:underline">
                        {t('site.docs')}
                    </Link>
                    <Link href={blogIndex()} className="hover:underline">
                        {t('site.blog')}
                    </Link>
                    <Link href={changelog()} className="hover:underline">
                        {t('site.changelog')}
                    </Link>
                    {billing.enabled && (
                        <Link href={pricing()} className="hover:underline">
                            {t('billing.pricing.nav')}
                        </Link>
                    )}
                    <a href={repositoryUrl} className="hover:underline">
                        {t('site.github')}
                    </a>
                    <Link href={legalShow('terms')} className="hover:underline">
                        {t('legal.terms')}
                    </Link>
                    <Link
                        href={legalShow('privacy')}
                        className="hover:underline"
                    >
                        {t('legal.privacy')}
                    </Link>
                    <CookieSettingsButton className="hover:underline" />
                    <span className="ml-auto">{t('site.footer_license')}</span>
                </div>
            </footer>
            <CookieConsent />
        </div>
    );
}
