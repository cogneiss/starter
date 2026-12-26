import type { Auth } from '@/types/auth';
import type {
    AnnouncementBanner,
    AppNotification,
    BillingStandingShared,
    CookieConsent,
    HelpTopic,
    Impersonator,
    Organization,
} from '@/types/generated';
import type { FlashToast } from '@/types/ui';

declare module 'react' {
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        flashDataType: {
            toast?: FlashToast;
            plainTextToken?: string;
            webhookSecret?: string;
        };
        sharedPageProps: {
            name: string;
            appUrl: string;
            auth: Auth;
            organization: Organization | null;
            memberAvatarUrl: string | null;
            organizations: Organization[];
            joinableOrganizations: boolean;
            impersonating: Impersonator | null;
            announcements: AnnouncementBanner[];
            billing: BillingStandingShared;
            twoFactorDeadline: string | null;
            aiAssist: boolean;
            helpTopic: HelpTopic | null;
            locale: string;
            supportedLocales: string[];
            translations: Record<string, string>;
            sidebarOpen: boolean;
            unreadNotifications: number;
            doNotTrack: boolean;
            cookieConsent: CookieConsent;
            recentNotifications: AppNotification[];
            [key: string]: unknown;
        };
    }
}
