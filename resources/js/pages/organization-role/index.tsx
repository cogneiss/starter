import { Head, Link, router } from '@inertiajs/react';
import { useConfirm } from '@/components/confirm-dialog';
import Heading from '@/components/heading';
import PlanUpgradeNotice from '@/components/plan-upgrade-notice';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import SettingsLayout from '@/layouts/settings/layout';
import { useTranslate } from '@/lib/i18n';
import { create, destroy, edit, index } from '@/routes/organization-role';
import type { BreadcrumbItem, OrganizationRole } from '@/types';

export default function Roles({
    roles,
    canCreate,
    planGated,
}: {
    roles: OrganizationRole[];
    canCreate: boolean;
    planGated: boolean;
}) {
    const t = useTranslate();
    const confirm = useConfirm();

    async function deleteRole(role: OrganizationRole) {
        const confirmed = await confirm({
            title: t('organization_roles.delete_title'),
            description: t('organization_roles.delete_description'),
            confirmLabel: t('organization_roles.delete'),
            cancelLabel: t('organization_roles.delete_cancel'),
            intent: 'destructive',
        });

        if (confirmed) {
            router.delete(destroy({ role: role.id }).url, {
                preserveScroll: true,
            });
        }
    }

    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('organization_roles.title'), href: index() },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('organization_roles.title')} />

            <h1 className="sr-only">{t('organization_roles.title')}</h1>

            <SettingsLayout>
                <div className="space-y-6">
                    <Heading
                        variant="small"
                        title={t('organization_roles.title')}
                        description={t('organization_roles.description')}
                    />

                    {planGated && <PlanUpgradeNotice feature="custom_roles" />}

                    {canCreate && (
                        <Button
                            render={<Link href={create()} />}
                            data-test="create-role-button"
                        >
                            {t('organization_roles.create')}
                        </Button>
                    )}

                    {roles.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            {t('organization_roles.empty')}
                        </p>
                    ) : (
                        <ul
                            className="space-y-3"
                            data-test="organization-roles"
                        >
                            {roles.map((item) => (
                                <li
                                    key={item.id}
                                    className="flex items-center justify-between gap-3 rounded-md border p-4 text-sm"
                                >
                                    <div className="space-y-1">
                                        <div className="flex items-center gap-2">
                                            <span className="font-medium">
                                                {item.name}
                                            </span>

                                            {item.protected && (
                                                <Badge variant="secondary">
                                                    {t(
                                                        'organization_roles.protected_badge',
                                                    )}
                                                </Badge>
                                            )}
                                        </div>

                                        <p className="text-muted-foreground">
                                            {t('organization_roles.members')}:{' '}
                                            {item.memberCount}
                                        </p>
                                    </div>

                                    <div className="flex gap-2">
                                        <Button
                                            render={
                                                <Link
                                                    href={edit({
                                                        role: item.id,
                                                    })}
                                                />
                                            }
                                            size="sm"
                                            variant="secondary"
                                        >
                                            {item.editable
                                                ? t('organization_roles.edit')
                                                : t('organization_roles.view')}
                                        </Button>

                                        {item.editable && (
                                            <Button
                                                size="sm"
                                                variant="destructive"
                                                onClick={() =>
                                                    void deleteRole(item)
                                                }
                                                data-test="delete-role"
                                            >
                                                {t('organization_roles.delete')}
                                            </Button>
                                        )}
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                </div>
            </SettingsLayout>
        </AppLayout>
    );
}
