import { Link, usePage } from '@inertiajs/react';
import type { PropsWithChildren } from 'react';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { Separator } from '@/components/ui/separator';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { cn, toUrl } from '@/lib/utils';
import { index as aiProposals } from '@/routes/ai-proposal';
import { edit as editApiTokens } from '@/routes/api-token';
import { edit as editAppearance } from '@/routes/appearance';
import { index as auditLog } from '@/routes/audit-log';
import { show as showBrowserSessions } from '@/routes/browser-session';
import { edit as editOrganization } from '@/routes/organization';
import { index as accessRequests } from '@/routes/organization-access-request';
import { show as showBilling } from '@/routes/organization-billing';
import { index as organizationDomains } from '@/routes/organization-domain';
import { index as organizationExports } from '@/routes/organization-export';
import { edit as editMembers } from '@/routes/organization-member';
import { index as organizationRoles } from '@/routes/organization-role';
import { edit as editOrganizationSecurity } from '@/routes/organization-security';
import { show as showPasskeys } from '@/routes/passkey';
import { edit as editPassword } from '@/routes/password';
import { index as supportAccess } from '@/routes/support-access';
import { show as showTwoFactor } from '@/routes/two-factor';
import { edit as editNotifications } from '@/routes/user-notification-preference';
import { edit } from '@/routes/user-profile';
import { edit as editWebhooks } from '@/routes/webhook';
import type { NavItem } from '@/types';

const sidebarNavItems: NavItem[] = [
    {
        title: 'Profile',
        href: edit(),
        icon: null,
    },
    {
        title: 'Password',
        href: editPassword(),
        icon: null,
    },
    {
        title: 'Two-Factor Auth',
        href: showTwoFactor(),
        icon: null,
    },
    {
        title: 'Passkeys',
        href: showPasskeys(),
        icon: null,
    },
    {
        title: 'Browser Sessions',
        href: showBrowserSessions(),
        icon: null,
    },
    {
        title: 'Organization',
        href: editOrganization(),
        icon: null,
    },
    {
        title: 'Security',
        href: editOrganizationSecurity(),
        icon: null,
    },
    {
        title: 'Domains',
        href: organizationDomains(),
        icon: null,
    },
    {
        title: 'Access requests',
        href: accessRequests(),
        icon: null,
    },
    {
        title: 'Data export',
        href: organizationExports(),
        icon: null,
    },
    {
        title: 'Members',
        href: editMembers(),
        icon: null,
    },
    {
        title: 'Roles',
        href: organizationRoles(),
        icon: null,
    },
    {
        title: 'Billing',
        href: showBilling(),
        icon: null,
    },
    {
        title: 'Notifications',
        href: editNotifications(),
        icon: null,
    },
    {
        title: 'API Tokens',
        href: editApiTokens(),
        icon: null,
    },
    {
        title: 'Support Access',
        href: supportAccess(),
        icon: null,
    },
    {
        title: 'Webhooks',
        href: editWebhooks(),
        icon: null,
    },
    {
        title: 'AI Proposals',
        href: aiProposals(),
        icon: null,
    },
    {
        title: 'Audit Log',
        href: auditLog(),
        icon: null,
    },
    {
        title: 'Appearance',
        href: editAppearance(),
        icon: null,
    },
];

export default function SettingsLayout({ children }: PropsWithChildren) {
    const { isCurrentOrParentUrl } = useCurrentUrl();
    const hiddenUrls: string[] = [];

    // Billing is hidden while it is switched off or the organization is
    // personal; the server answers 404 for both anyway.
    const { organization } = usePage().props;

    if (organization?.billing_enabled !== true) {
        hiddenUrls.push(toUrl(showBilling()));
    }

    const navItems = sidebarNavItems.filter(
        (item) => !hiddenUrls.includes(toUrl(item.href)),
    );

    // When server-side rendering, we only render the layout on the client...
    if (typeof window === 'undefined') {
        return null;
    }

    return (
        <div className="px-4 py-6">
            <Heading
                title="Settings"
                description="Manage your profile and account settings"
            />

            <div className="flex flex-col lg:flex-row lg:space-x-12">
                <aside className="w-full max-w-xl lg:w-48">
                    <nav
                        className="flex flex-col space-y-1 space-x-0"
                        aria-label="Settings"
                    >
                        {navItems.map((item, index) => (
                            <Button
                                key={`${toUrl(item.href)}-${index}`}
                                size="sm"
                                variant="ghost"
                                render={<Link href={item.href} />}
                                className={cn('w-full justify-start', {
                                    'bg-muted': isCurrentOrParentUrl(item.href),
                                })}
                            >
                                {item.icon && <item.icon className="h-4 w-4" />}
                                {item.title}
                            </Button>
                        ))}
                    </nav>
                </aside>

                <Separator className="my-6 lg:hidden" />

                <div className="flex-1 md:max-w-2xl">
                    <section className="max-w-xl space-y-12">
                        {children}
                    </section>
                </div>
            </div>
        </div>
    );
}
