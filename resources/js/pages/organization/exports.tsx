import { Form, Head } from '@inertiajs/react';
import OrganizationExportController from '@/actions/App/Http/Controllers/OrganizationExportController';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { usePollWhile } from '@/hooks/use-poll-while';
import AppLayout from '@/layouts/app-layout';
import SettingsLayout from '@/layouts/settings/layout';
import { useTranslate } from '@/lib/i18n';
import { index } from '@/routes/organization-export';
import type { BreadcrumbItem, OrganizationExport } from '@/types';

type Props = {
    exports: OrganizationExport[];
};

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Data export',
        href: index(),
    },
];

function formatSize(bytes: number | null): string {
    if (bytes === null) {
        return '';
    }

    return `${(bytes / 1024 / 1024).toFixed(2)} MB`;
}

export default function Exports({ exports }: Props) {
    const t = useTranslate();

    usePollWhile(
        exports.some(
            (item) => item.status === 'pending' || item.status === 'building',
        ),
        ['exports'],
    );

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('organization_export.title')} />

            <h1 className="sr-only">{t('organization_export.title')}</h1>

            <SettingsLayout>
                <div className="space-y-6">
                    <Heading
                        variant="small"
                        title={t('organization_export.title')}
                        description={t('organization_export.description')}
                    />

                    <Form
                        {...OrganizationExportController.store.form()}
                        options={{ preserveScroll: true }}
                    >
                        {({ processing }) => (
                            <Button
                                type="submit"
                                variant="secondary"
                                disabled={processing}
                                data-test="request-organization-export"
                            >
                                {t('organization_export.request')}
                            </Button>
                        )}
                    </Form>

                    {exports.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            {t('organization_export.empty')}
                        </p>
                    ) : (
                        <ul
                            className="space-y-3"
                            data-test="organization-exports"
                        >
                            {exports.map((item) => (
                                <li
                                    key={item.id}
                                    className="space-y-1 rounded-md border p-3 text-sm"
                                >
                                    <div className="flex items-center justify-between gap-3">
                                        <span className="flex items-center gap-2 font-medium">
                                            {(item.status === 'pending' ||
                                                item.status === 'building') && (
                                                <Spinner />
                                            )}
                                            {t(
                                                `organization_export.status_${item.status}`,
                                            )}
                                        </span>

                                        {item.downloadUrl !== null && (
                                            <Button
                                                size="sm"
                                                variant="secondary"
                                                nativeButton={false}
                                                render={
                                                    <a href={item.downloadUrl}>
                                                        {t(
                                                            'organization_export.download',
                                                        )}
                                                    </a>
                                                }
                                            />
                                        )}
                                    </div>

                                    <p className="text-muted-foreground">
                                        {new Date(
                                            item.createdAt,
                                        ).toLocaleString()}
                                        {item.requestedBy !== null &&
                                            ` · ${t('organization_export.requested_by')} ${item.requestedBy}`}
                                        {item.sizeBytes !== null &&
                                            ` · ${formatSize(item.sizeBytes)}`}
                                    </p>

                                    {item.expiresAt !== null && (
                                        <p className="text-muted-foreground">
                                            {t('organization_export.expires')}{' '}
                                            {new Date(
                                                item.expiresAt,
                                            ).toLocaleString()}
                                        </p>
                                    )}

                                    {item.checksumSha256 !== null && (
                                        <p className="font-mono text-xs break-all text-muted-foreground">
                                            {t('organization_export.checksum')}{' '}
                                            {item.checksumSha256}
                                        </p>
                                    )}

                                    {item.failureReason !== null && (
                                        <p className="text-destructive">
                                            {t(item.failureReason)}
                                        </p>
                                    )}
                                </li>
                            ))}
                        </ul>
                    )}
                </div>
            </SettingsLayout>
        </AppLayout>
    );
}
