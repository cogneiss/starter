import { Head, router } from '@inertiajs/react';
import ArchivedOrganizationController from '@/actions/App/Http/Controllers/ArchivedOrganizationController';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import SettingsLayout from '@/layouts/settings/layout';
import { useTranslate } from '@/lib/i18n';
import { index } from '@/routes/organization-archived';
import type { ArchivedOrganization, BreadcrumbItem } from '@/types';

type Props = {
    organizations: ArchivedOrganization[];
};

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Archived organizations',
        href: index(),
    },
];

export default function Archived({ organizations }: Props) {
    const t = useTranslate();

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('organization_archive.archived_title')} />

            <h1 className="sr-only">
                {t('organization_archive.archived_title')}
            </h1>

            <SettingsLayout>
                <div className="space-y-6">
                    <Heading
                        variant="small"
                        title={t('organization_archive.archived_title')}
                        description={t('organization_archive.archived_summary')}
                    />

                    {organizations.length === 0 ? (
                        <p
                            className="text-sm text-muted-foreground"
                            data-test="archived-empty"
                        >
                            {t('organization_archive.empty')}
                        </p>
                    ) : (
                        <ul className="divide-y rounded-lg border">
                            {organizations.map((organization) => (
                                <li
                                    key={organization.id}
                                    className="flex items-center justify-between gap-4 p-4"
                                    data-test={`archived-${organization.id}`}
                                >
                                    <div className="space-y-0.5">
                                        <p className="font-medium">
                                            {organization.name}
                                        </p>
                                        <p className="text-sm text-muted-foreground">
                                            {t(
                                                'organization_archive.restorable_until',
                                            )}{' '}
                                            {new Date(
                                                organization.restorable_until,
                                            ).toLocaleDateString()}
                                        </p>
                                    </div>

                                    <Button
                                        type="button"
                                        variant="secondary"
                                        data-test={`restore-${organization.id}`}
                                        onClick={() =>
                                            router.patch(
                                                ArchivedOrganizationController.update.url(
                                                    organization.id,
                                                ),
                                            )
                                        }
                                    >
                                        {t('organization_archive.restore')}
                                    </Button>
                                </li>
                            ))}
                        </ul>
                    )}
                </div>
            </SettingsLayout>
        </AppLayout>
    );
}
