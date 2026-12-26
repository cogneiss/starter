import { usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { AnnouncementBanners } from '@/components/announcement-banners';
import { BillingStandingBanner } from '@/components/billing-standing-banner';
import { CookieConsent } from '@/components/cookie-consent';
import { ImpersonationBanner } from '@/components/impersonation-banner';
import { RouteAnnouncer } from '@/components/route-announcer';
import { TwoFactorDeadlineBanner } from '@/components/two-factor-deadline-banner';
import { SidebarProvider } from '@/components/ui/sidebar';
import type { AppVariant } from '@/types';

type Props = {
    children: ReactNode;
    variant?: AppVariant;
};

export function AppShell({ children, variant = 'sidebar' }: Props) {
    const isOpen = usePage().props.sidebarOpen;

    if (variant === 'header') {
        return (
            <div className="flex min-h-screen w-full flex-col">
                <ImpersonationBanner />
                <BillingStandingBanner />
                <TwoFactorDeadlineBanner />
                <AnnouncementBanners />
                <RouteAnnouncer />
                {children}
                <CookieConsent />
            </div>
        );
    }

    return (
        <div className="flex min-h-screen w-full flex-col">
            <ImpersonationBanner />
            <BillingStandingBanner />
            <TwoFactorDeadlineBanner />
            <AnnouncementBanners />
            <RouteAnnouncer />
            <SidebarProvider defaultOpen={isOpen}>{children}</SidebarProvider>
            <CookieConsent />
        </div>
    );
}
