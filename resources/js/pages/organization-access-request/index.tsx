import { Head, Link, router } from '@inertiajs/react';
import Heading from '@/components/heading';
import PlanUpgradeNotice from '@/components/plan-upgrade-notice';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import SettingsLayout from '@/layouts/settings/layout';
import { useTranslate } from '@/lib/i18n';
import { index, update } from '@/routes/organization-access-request';
import type {
    AccessRequest,
    AccessRequestStatus,
    BreadcrumbItem,
} from '@/types';

const statuses: AccessRequestStatus[] = [
    'pending',
    'approved',
    'rejected',
    'withdrawn',
];

export default function AccessRequests({
    status,
    requests,
    planGated,
}: {
    status: AccessRequestStatus;
    requests: AccessRequest[];
    planGated: boolean;
}) {
    const t = useTranslate();

    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('access_requests.title'), href: index() },
    ];

    const decide = (item: AccessRequest, decision: 'approve' | 'reject') =>
        router.patch(
            update({ accessRequest: item.id }).url,
            { decision },
            { preserveScroll: true },
        );

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('access_requests.title')} />

            <h1 className="sr-only">{t('access_requests.title')}</h1>

            <SettingsLayout>
                <div className="space-y-6">
                    <Heading
                        variant="small"
                        title={t('access_requests.title')}
                        description={t('access_requests.description')}
                    />

                    {planGated && <PlanUpgradeNotice feature="domain_join" />}

                    <nav className="flex gap-2" data-test="access-request-tabs">
                        {statuses.map((item) => (
                            <Button
                                key={item}
                                size="sm"
                                variant={
                                    item === status ? 'default' : 'secondary'
                                }
                                render={
                                    <Link
                                        href={index({
                                            query: { status: item },
                                        })}
                                        preserveScroll
                                    />
                                }
                            >
                                {t(`access_requests.status_${item}`)}
                            </Button>
                        ))}
                    </nav>

                    {requests.length === 0 ? (
                        <p
                            className="text-sm text-muted-foreground"
                            data-test="access-requests-empty"
                        >
                            {t('access_requests.empty')}
                        </p>
                    ) : (
                        <ul
                            className="divide-y rounded-lg border"
                            data-test="access-requests"
                        >
                            {requests.map((item) => (
                                <li
                                    key={item.id}
                                    className="flex items-center justify-between gap-4 p-4"
                                >
                                    <div className="space-y-0.5 text-sm">
                                        <p className="font-medium">
                                            {item.name}
                                        </p>
                                        <p className="text-muted-foreground">
                                            {item.email} ·{' '}
                                            {new Date(
                                                item.createdAt,
                                            ).toLocaleString()}
                                        </p>
                                    </div>

                                    {item.status === 'pending' ? (
                                        <div className="flex gap-2">
                                            <Button
                                                size="sm"
                                                onClick={() =>
                                                    decide(item, 'approve')
                                                }
                                                data-test="approve-request"
                                            >
                                                {t('access_requests.approve')}
                                            </Button>
                                            <Button
                                                size="sm"
                                                variant="destructive"
                                                onClick={() =>
                                                    decide(item, 'reject')
                                                }
                                                data-test="reject-request"
                                            >
                                                {t('access_requests.reject')}
                                            </Button>
                                        </div>
                                    ) : (
                                        <Badge variant="secondary">
                                            {t(
                                                `access_requests.status_${item.status}`,
                                            )}
                                        </Badge>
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
