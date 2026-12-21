import type { Auth } from '@/types/auth';
import type {
    AnnouncementBanner,
    AppNotification,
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
            aiAssist: boolean;
            helpTopic: HelpTopic | null;
            locale: string;
            supportedLocales: string[];
            translations: Record<string, string>;
            sidebarOpen: boolean;
            unreadNotifications: number;
            doNotTrack: boolean;
            recentNotifications: AppNotification[];
            [key: string]: unknown;
        };
    }
}
