import { Head, Link, router } from '@inertiajs/react';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { useTranslate } from '@/lib/i18n';
import { index } from '@/routes/admin';
import { index as waitlistIndex, update } from '@/routes/admin/waitlist';
import type { BreadcrumbItem, WaitlistEntry, WaitlistStatus } from '@/types';

type Props = {
    entries: WaitlistEntry[];
    status: WaitlistStatus | null;
};

const filters = ['pending', 'approved', 'rejected'] as const;

export default function Waitlist({ entries, status }: Props) {
    const t = useTranslate();

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Admin', href: index() },
        { title: t('waitlist.admin_title'), href: waitlistIndex() },
    ];

    const decide = (id: string, decision: 'approved' | 'rejected') => {
        router.patch(update.url(id), { status: decision });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('waitlist.admin_title')} />

            <h1 className="sr-only">{t('waitlist.admin_title')}</h1>

            <div className="space-y-6 p-4">
                <Heading title={t('waitlist.admin_title')} />

                <nav className="flex gap-2 text-sm">
                    <Link
                        href={waitlistIndex()}
                        className={status === null ? 'underline' : ''}
                    >
                        {t('waitlist.all')}
                    </Link>
                    {filters.map((filter) => (
                        <Link
                            key={filter}
                            href={waitlistIndex({ query: { status: filter } })}
                            className={status === filter ? 'underline' : ''}
                        >
                            {t(`waitlist.${filter}`)}
                        </Link>
                    ))}
                </nav>

                {entries.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        {t('waitlist.empty')}
                    </p>
                ) : (
                    <table className="w-full text-sm">
                        <thead>
                            <tr className="text-left text-muted-foreground">
                                <th className="py-2">{t('waitlist.email')}</th>
                                <th>{t('waitlist.name')}</th>
                                <th>{t('waitlist.joined')}</th>
                                <th>Status</th>
                                <th>
                                    <span className="sr-only">Actions</span>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {entries.map((entry) => (
                                <tr key={entry.id} className="border-t">
                                    <td className="py-2">{entry.email}</td>
                                    <td>{entry.name}</td>
                                    <td>
                                        {new Date(
                                            entry.created_at,
                                        ).toLocaleDateString()}
                                    </td>
                                    <td>{t(`waitlist.${entry.status}`)}</td>
                                    <td className="flex justify-end gap-2 py-1">
                                        {entry.status !== 'approved' && (
                                            <Button
                                                size="sm"
                                                onClick={() =>
                                                    decide(entry.id, 'approved')
                                                }
                                            >
                                                {t('waitlist.approve')}
                                            </Button>
                                        )}
                                        {entry.status !== 'rejected' && (
                                            <Button
                                                size="sm"
                                                variant="outline"
                                                onClick={() =>
                                                    decide(entry.id, 'rejected')
                                                }
                                            >
                                                {t('waitlist.reject')}
                                            </Button>
                                        )}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                )}
            </div>
        </AppLayout>
    );
}
