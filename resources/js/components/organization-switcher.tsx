import { Link, router, usePage } from '@inertiajs/react';
import { Check, ChevronsUpDown, Plus, UsersRound } from 'lucide-react';
import { OrganizationAvatar } from '@/components/organization-logo-form';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { useTranslate } from '@/lib/i18n';
import { create } from '@/routes/organization';
import { index as joinIndex } from '@/routes/organization-join';
import { update } from '@/routes/organization-switch';
import type { Organization } from '@/types';

export function OrganizationSwitcher() {
    const { organization, organizations, joinableOrganizations } =
        usePage().props;
    const t = useTranslate();

    // B2C apps never see the concept: a lone personal organization stays hidden,
    // unless an organization is open to the person by email domain.
    if (
        organization === null ||
        (organizations.length === 1 && organizations[0]?.personal === true)
    ) {
        return joinableOrganizations ? (
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton
                        render={<Link href={joinIndex()} />}
                        data-test="join-team-link"
                    >
                        <UsersRound className="size-4" />
                        <span className="truncate">
                            {t('domain_join.link')}
                        </span>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        ) : null;
    }

    const switchTo = (target: Organization) => {
        if (target.id !== organization.id) {
            router.put(update(), { organization: target.id });
        }
    };

    return (
        <SidebarMenu>
            <SidebarMenuItem>
                <DropdownMenu>
                    <DropdownMenuTrigger
                        render={
                            <SidebarMenuButton
                                className="text-sidebar-accent-foreground data-[popup-open]:bg-sidebar-accent"
                                data-test="organization-switcher"
                            />
                        }
                    >
                        <OrganizationAvatar
                            organization={organization}
                            className="size-5 rounded-md"
                        />
                        <span className="truncate">{organization.name}</span>
                        <ChevronsUpDown className="ml-auto size-4" />
                    </DropdownMenuTrigger>

                    <DropdownMenuContent className="min-w-56 rounded-lg">
                        {organizations.map((item) => (
                            <DropdownMenuItem
                                key={item.id}
                                onClick={() => switchTo(item)}
                            >
                                <span className="truncate">{item.name}</span>
                                {item.id === organization.id && (
                                    <Check className="ml-auto size-4" />
                                )}
                            </DropdownMenuItem>
                        ))}

                        <DropdownMenuSeparator />

                        {joinableOrganizations && (
                            <DropdownMenuItem
                                onClick={() => router.visit(joinIndex())}
                                data-test="join-team-link"
                            >
                                <UsersRound className="size-4" />
                                {t('domain_join.link')}
                            </DropdownMenuItem>
                        )}

                        <DropdownMenuItem
                            onClick={() => router.visit(create())}
                            data-test="create-organization-link"
                        >
                            <Plus className="size-4" />
                            New organization
                        </DropdownMenuItem>
                    </DropdownMenuContent>
                </DropdownMenu>
            </SidebarMenuItem>
        </SidebarMenu>
    );
}
