import { Head, router } from '@inertiajs/react';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { useTranslate } from '@/lib/i18n';
import { destroy, index, store } from '@/routes/organization-join';
import type { BreadcrumbItem, JoinableOrganization } from '@/types';

export default function OrganizationJoin({
    organizations,
}: {
    organizations: JoinableOrganization[];
}) {
    const t = useTranslate();

    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('domain_join.title'), href: index() },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('domain_join.title')} />

            <h1 className="sr-only">{t('domain_join.title')}</h1>

            <div className="mx-auto w-full max-w-2xl space-y-6 p-4">
                <Heading
                    variant="small"
                    title={t('domain_join.title')}
                    description={t('domain_join.description')}
                />

                {organizations.length === 0 ? (
                    <p
                        className="text-sm text-muted-foreground"
                        data-test="join-empty"
                    >
                        {t('domain_join.empty')}
                    </p>
                ) : (
                    <ul className="divide-y rounded-lg border">
                        {organizations.map((item) => (
                            <li
                                key={item.domainId}
                                className="flex items-center justify-between gap-4 p-4"
                                data-test={`joinable-${item.domainId}`}
                            >
                                <div className="flex items-center gap-3">
                                    {item.logoUrl !== null && (
                                        <img
                                            src={item.logoUrl}
                                            alt=""
                                            className="size-8 rounded-md"
                                        />
                                    )}
                                    <div className="space-y-1">
                                        <p className="font-medium">
                                            {item.name}
                                        </p>
                                        <Badge variant="secondary">
                                            {item.joinMode === 'auto'
                                                ? t('domain_join.auto_badge')
                                                : t(
                                                      'domain_join.request_badge',
                                                  )}
                                        </Badge>
                                    </div>
                                </div>

                                {item.pendingRequestId !== null ? (
                                    <div className="flex items-center gap-3">
                                        <span className="text-sm text-muted-foreground">
                                            {t('domain_join.pending')}
                                        </span>
                                        <Button
                                            size="sm"
                                            variant="secondary"
                                            onClick={() =>
                                                router.delete(
                                                    destroy({
                                                        accessRequest:
                                                            item.pendingRequestId ??
                                                            '',
                                                    }).url,
                                                )
                                            }
                                            data-test="withdraw-request"
                                        >
                                            {t('domain_join.withdraw')}
                                        </Button>
                                    </div>
                                ) : (
                                    <Button
                                        size="sm"
                                        onClick={() =>
                                            router.post(store().url, {
                                                domain_id: item.domainId,
                                            })
                                        }
                                        data-test="join-organization"
                                    >
                                        {item.joinMode === 'auto'
                                            ? t('domain_join.join')
                                            : t('domain_join.request')}
                                    </Button>
                                )}
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </AppLayout>
    );
}
