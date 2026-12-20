import { Head, router, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import SettingsLayout from '@/layouts/settings/layout';
import { useTranslate } from '@/lib/i18n';
import { destroy, index, store } from '@/routes/support-access';
import type { BreadcrumbItem, SupportAccessGrant } from '@/types';

export default function SupportAccess({
    grants,
    maxHours,
}: {
    grants: SupportAccessGrant[];
    maxHours: number;
}) {
    const t = useTranslate();

    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('support_access.title'), href: index() },
    ];

    const form = useForm('post', store().url, {
        hours: '24',
        note: '',
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();

        form.submit({
            preserveScroll: true,
            onSuccess: () => form.reset('note'),
        });
    };

    const active = grants.find((grant) => grant.active);
    const past = grants.filter((grant) => !grant.active);

    const statusOf = (grant: SupportAccessGrant) =>
        grant.revokedAt
            ? t('support_access.revoked')
            : t('support_access.expired');

    const uses = (grant: SupportAccessGrant) =>
        grant.uses.length === 0 ? (
            <p className="text-sm text-muted-foreground">
                {t('support_access.not_used')}
            </p>
        ) : (
            <ul className="text-sm text-muted-foreground">
                {grant.uses.map((use) => (
                    <li key={`${use.staffName}-${use.startedAt}`}>
                        {t('support_access.used_by')} {use.staffName}{' '}
                        {new Date(use.startedAt).toLocaleString()}
                        {use.endedAt === null &&
                            ` (${t('support_access.ongoing')})`}
                    </li>
                ))}
            </ul>
        );

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('support_access.title')} />

            <h1 className="sr-only">{t('support_access.title')}</h1>

            <SettingsLayout>
                <div className="space-y-6">
                    <Heading
                        variant="small"
                        title={t('support_access.title')}
                        description={t('support_access.description')}
                    />

                    {active ? (
                        <div
                            className="space-y-2 rounded-md border p-4"
                            data-test="active-grant"
                        >
                            <p className="text-sm font-medium">
                                {t('support_access.active')}{' '}
                                {new Date(active.expiresAt).toLocaleString()}
                            </p>

                            {active.note && (
                                <p className="text-sm text-muted-foreground">
                                    {active.note}
                                </p>
                            )}

                            {uses(active)}

                            <Button
                                variant="destructive"
                                size="sm"
                                onClick={() =>
                                    router.delete(
                                        destroy({ grant: active.id }).url,
                                        { preserveScroll: true },
                                    )
                                }
                                data-test="revoke-grant"
                            >
                                {t('support_access.revoke')}
                            </Button>
                        </div>
                    ) : (
                        <p className="text-sm text-muted-foreground">
                            {t('support_access.none')}
                        </p>
                    )}

                    <form onSubmit={submit} className="space-y-6">
                        <div className="grid gap-2">
                            <Label htmlFor="hours">
                                {t('support_access.hours').replace(
                                    ':max',
                                    String(maxHours),
                                )}
                            </Label>

                            <Input
                                id="hours"
                                type="number"
                                min={1}
                                max={maxHours}
                                value={form.data.hours}
                                onChange={(event) =>
                                    form.setData('hours', event.target.value)
                                }
                                name="hours"
                                required
                            />

                            <InputError message={form.errors.hours} />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="note">
                                {t('support_access.note')}
                            </Label>

                            <Input
                                id="note"
                                value={form.data.note}
                                onChange={(event) =>
                                    form.setData('note', event.target.value)
                                }
                                name="note"
                                maxLength={500}
                            />

                            <InputError message={form.errors.note} />
                        </div>

                        <Button
                            type="submit"
                            disabled={form.processing}
                            data-test="grant-access-button"
                        >
                            {active
                                ? t('support_access.extend')
                                : t('support_access.grant')}
                        </Button>
                    </form>

                    {past.length > 0 && (
                        <div className="space-y-3">
                            <h3 className="text-sm font-medium">
                                {t('support_access.history')}
                            </h3>

                            {past.map((grant) => (
                                <div
                                    key={grant.id}
                                    className="space-y-1 rounded-md border p-4"
                                >
                                    <p className="text-sm">
                                        {statusOf(grant)}:{' '}
                                        {new Date(
                                            grant.revokedAt ?? grant.expiresAt,
                                        ).toLocaleString()}
                                        {grant.grantedByName &&
                                            ` · ${t('support_access.granted_by')} ${grant.grantedByName}`}
                                    </p>

                                    {uses(grant)}
                                </div>
                            ))}
                        </div>
                    )}
                </div>
            </SettingsLayout>
        </AppLayout>
    );
}
