import { Head, router, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import PlanUpgradeNotice from '@/components/plan-upgrade-notice';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import SettingsLayout from '@/layouts/settings/layout';
import { useTranslate } from '@/lib/i18n';
import {
    destroy,
    index,
    store,
    update,
    verify,
} from '@/routes/organization-domain';
import type {
    BreadcrumbItem,
    DomainJoinMode,
    DomainPurpose,
    OrganizationDomain,
} from '@/types';

const purposes: DomainPurpose[] = ['email', 'host'];

const joinModes: DomainJoinMode[] = ['auto', 'request'];

function JoinSettings({
    domain,
    roles,
}: {
    domain: OrganizationDomain;
    roles: string[];
}) {
    const t = useTranslate();

    const form = useForm('patch', update({ domain: domain.id }).url, {
        join_mode: domain.joinMode ?? '',
        join_role: domain.joinRole ?? '',
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();

        form.transform((data) => ({
            join_mode: data.join_mode === '' ? null : data.join_mode,
            join_role: data.join_role === '' ? null : data.join_role,
        }));
        form.submit({ preserveScroll: true });
    };

    return (
        <form
            onSubmit={submit}
            className="space-y-2 border-t pt-3"
            data-test="domain-join-form"
        >
            <p className="font-medium">
                {t('organization_domains.join.title')}
            </p>

            <div className="grid gap-2">
                <Label htmlFor={`join-mode-${domain.id}`}>
                    {t('organization_domains.join.mode')}
                </Label>

                <select
                    id={`join-mode-${domain.id}`}
                    value={form.data.join_mode}
                    onChange={(event) =>
                        form.setData(
                            'join_mode',
                            joinModes.find(
                                (mode) => mode === event.target.value,
                            ) ?? '',
                        )
                    }
                    className="h-9 rounded-md border bg-background px-3 text-sm"
                >
                    <option value="">
                        {t('organization_domains.join.off')}
                    </option>
                    <option value="auto">
                        {t('organization_domains.join.auto')}
                    </option>
                    <option value="request">
                        {t('organization_domains.join.request')}
                    </option>
                </select>

                <InputError message={form.errors.join_mode} />
            </div>

            {form.data.join_mode !== '' && (
                <div className="grid gap-2">
                    <Label htmlFor={`join-role-${domain.id}`}>
                        {t('organization_domains.join.role')}
                    </Label>

                    <select
                        id={`join-role-${domain.id}`}
                        value={form.data.join_role}
                        onChange={(event) =>
                            form.setData('join_role', event.target.value)
                        }
                        className="h-9 rounded-md border bg-background px-3 text-sm"
                    >
                        <option value="">
                            {t('organization_domains.join.default_role')}
                        </option>
                        {roles.map((role) => (
                            <option key={role} value={role}>
                                {role}
                            </option>
                        ))}
                    </select>

                    <InputError message={form.errors.join_role} />
                </div>
            )}

            <Button
                type="submit"
                size="sm"
                variant="secondary"
                disabled={form.processing}
                data-test="save-domain-join"
            >
                {t('organization_domains.join.save')}
            </Button>
        </form>
    );
}

export default function Domains({
    domains,
    roles,
    planGates,
}: {
    domains: OrganizationDomain[];
    roles: string[];
    planGates: { customDomains: boolean; domainJoin: boolean };
}) {
    const t = useTranslate();

    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('organization_domains.title'), href: index() },
    ];

    const form = useForm('post', store().url, {
        domain: '',
        purpose: 'email' as DomainPurpose,
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();

        form.submit({
            preserveScroll: true,
            onSuccess: () => form.reset('domain'),
        });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('organization_domains.title')} />

            <h1 className="sr-only">{t('organization_domains.title')}</h1>

            <SettingsLayout>
                <div className="space-y-6">
                    <Heading
                        variant="small"
                        title={t('organization_domains.title')}
                        description={t('organization_domains.description')}
                    />

                    {planGates.customDomains && (
                        <PlanUpgradeNotice feature="custom_domains" />
                    )}

                    {planGates.domainJoin && (
                        <PlanUpgradeNotice feature="domain_join" />
                    )}

                    <form onSubmit={submit} className="space-y-6">
                        <div className="grid gap-2">
                            <Label htmlFor="domain">
                                {t('organization_domains.domain')}
                            </Label>

                            <Input
                                id="domain"
                                name="domain"
                                value={form.data.domain}
                                placeholder={t(
                                    'organization_domains.domain_placeholder',
                                )}
                                onChange={(event) =>
                                    form.setData('domain', event.target.value)
                                }
                                required
                            />

                            <InputError message={form.errors.domain} />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="purpose">
                                {t('organization_domains.purpose')}
                            </Label>

                            <select
                                id="purpose"
                                name="purpose"
                                value={form.data.purpose}
                                onChange={(event) =>
                                    form.setData(
                                        'purpose',
                                        purposes.find(
                                            (purpose) =>
                                                purpose === event.target.value,
                                        ) ?? 'email',
                                    )
                                }
                                className="h-9 rounded-md border bg-background px-3 text-sm"
                            >
                                <option value="email">
                                    {t('organization_domains.purpose_email')}
                                </option>
                                <option value="host">
                                    {t('organization_domains.purpose_host')}
                                </option>
                            </select>

                            <InputError message={form.errors.purpose} />
                        </div>

                        <Button
                            type="submit"
                            disabled={form.processing}
                            data-test="add-domain-button"
                        >
                            {t('organization_domains.add')}
                        </Button>
                    </form>

                    {domains.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            {t('organization_domains.empty')}
                        </p>
                    ) : (
                        <ul
                            className="space-y-3"
                            data-test="organization-domains"
                        >
                            {domains.map((item) => (
                                <li
                                    key={item.id}
                                    className="space-y-2 rounded-md border p-4 text-sm"
                                >
                                    <div className="flex items-center justify-between gap-3">
                                        <span className="font-medium">
                                            {item.domain}
                                        </span>

                                        <Badge
                                            variant={
                                                item.verified
                                                    ? 'default'
                                                    : 'secondary'
                                            }
                                        >
                                            {item.verified
                                                ? t(
                                                      'organization_domains.verified_badge',
                                                  )
                                                : t(
                                                      'organization_domains.unverified_badge',
                                                  )}
                                        </Badge>
                                    </div>

                                    <p className="text-muted-foreground">
                                        {t(
                                            `organization_domains.purpose_${item.purpose}`,
                                        )}
                                        {item.lastCheckedAt !== null &&
                                            ` · ${t('organization_domains.last_checked')} ${new Date(item.lastCheckedAt).toLocaleString()}`}
                                    </p>

                                    {!item.verified && (
                                        <div className="space-y-1">
                                            <p className="text-muted-foreground">
                                                {t(
                                                    'organization_domains.publish',
                                                )}
                                            </p>
                                            <p className="font-mono text-xs break-all">
                                                {t(
                                                    'organization_domains.record_name',
                                                )}
                                                : {item.recordName}
                                            </p>
                                            <p className="font-mono text-xs break-all">
                                                {t(
                                                    'organization_domains.record_value',
                                                )}
                                                : {item.recordValue}
                                            </p>
                                        </div>
                                    )}

                                    {item.cnameTarget !== null && (
                                        <div className="space-y-1">
                                            <p className="text-muted-foreground">
                                                {t(
                                                    'organization_domains.host.cname',
                                                )}
                                            </p>
                                            <p className="font-mono text-xs break-all">
                                                {t(
                                                    'organization_domains.host.cname_target',
                                                )}
                                                : {item.cnameTarget}
                                            </p>
                                        </div>
                                    )}

                                    {item.verified &&
                                        item.purpose === 'email' && (
                                            <JoinSettings
                                                domain={item}
                                                roles={roles}
                                            />
                                        )}

                                    <div className="flex gap-2">
                                        {!item.verified && (
                                            <Button
                                                size="sm"
                                                variant="secondary"
                                                onClick={() =>
                                                    router.post(
                                                        verify({
                                                            domain: item.id,
                                                        }).url,
                                                        {},
                                                        {
                                                            preserveScroll: true,
                                                        },
                                                    )
                                                }
                                                data-test="verify-domain"
                                            >
                                                {t(
                                                    'organization_domains.verify',
                                                )}
                                            </Button>
                                        )}

                                        <Button
                                            size="sm"
                                            variant="destructive"
                                            onClick={() =>
                                                router.delete(
                                                    destroy({ domain: item.id })
                                                        .url,
                                                    { preserveScroll: true },
                                                )
                                            }
                                            data-test="remove-domain"
                                        >
                                            {t('organization_domains.remove')}
                                        </Button>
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
