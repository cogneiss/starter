import { Head, useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import OrganizationSecurityController from '@/actions/App/Http/Controllers/OrganizationSecurityController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { TwoFactorPolicyForm } from '@/components/two-factor-policy-form';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useUnsavedChanges } from '@/hooks/use-unsaved-changes';
import AppLayout from '@/layouts/app-layout';
import SettingsLayout from '@/layouts/settings/layout';
import { useTranslate } from '@/lib/i18n';
import { edit } from '@/routes/organization-security';
import type { BreadcrumbItem, OrganizationSecurity } from '@/types';

const MAX_RANGES = 50;

export default function Security({
    security,
}: {
    security: OrganizationSecurity;
}) {
    const t = useTranslate();
    const { errors } = usePage().props;

    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('organization_security.title'), href: edit() },
    ];

    const form = useForm('patch', OrganizationSecurityController.update().url, {
        allowed_ip_ranges: security.allowed_ip_ranges.map((range) => ({
            cidr: range.cidr,
            label: range.label ?? '',
        })),
        idle_timeout_minutes:
            security.idle_timeout_minutes === null
                ? ''
                : String(security.idle_timeout_minutes),
        confirm_lockout: false,
        password: '',
    });

    useUnsavedChanges(form.isDirty);

    const lockedOut = Boolean(
        form.errors.allowed_ip_ranges && !form.data.confirm_lockout,
    );

    const setRange = (index: number, key: 'cidr' | 'label', value: string) =>
        form.setData(
            'allowed_ip_ranges',
            form.data.allowed_ip_ranges.map((range, position) =>
                position === index ? { ...range, [key]: value } : range,
            ),
        );

    const submit = (event: FormEvent) => {
        event.preventDefault();

        form.submit({ preserveScroll: true });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('organization_security.title')} />

            <h1 className="sr-only">{t('organization_security.title')}</h1>

            <SettingsLayout>
                <div className="space-y-6">
                    <Heading
                        variant="small"
                        title={t('organization_security.title')}
                        description={t('organization_security.description')}
                    />

                    <form onSubmit={submit} className="space-y-8">
                        <section className="space-y-4">
                            <h2 className="text-sm font-medium">
                                {t('organization_security.ranges_heading')}
                            </h2>

                            <p className="text-sm text-muted-foreground">
                                {t('organization_security.ranges_help')}
                            </p>

                            {security.current_ip && (
                                <p className="text-sm text-muted-foreground">
                                    {t(
                                        'organization_security.current_ip',
                                    ).replace(':ip', security.current_ip)}
                                </p>
                            )}

                            {form.data.allowed_ip_ranges.map((range, index) => (
                                <div
                                    key={index}
                                    className="grid gap-2 sm:grid-cols-[1fr_1fr_auto] sm:items-end"
                                >
                                    <div className="grid gap-2">
                                        <Label htmlFor={`cidr-${index}`}>
                                            {t(
                                                'organization_security.cidr_label',
                                            )}
                                        </Label>

                                        <Input
                                            id={`cidr-${index}`}
                                            value={range.cidr}
                                            onChange={(event) =>
                                                setRange(
                                                    index,
                                                    'cidr',
                                                    event.target.value,
                                                )
                                            }
                                            placeholder={t(
                                                'organization_security.cidr_placeholder',
                                            )}
                                        />

                                        <InputError
                                            message={
                                                errors[
                                                    `allowed_ip_ranges.${index}.cidr`
                                                ]
                                            }
                                        />
                                    </div>

                                    <div className="grid gap-2">
                                        <Label htmlFor={`label-${index}`}>
                                            {t(
                                                'organization_security.label_label',
                                            )}
                                        </Label>

                                        <Input
                                            id={`label-${index}`}
                                            value={range.label}
                                            onChange={(event) =>
                                                setRange(
                                                    index,
                                                    'label',
                                                    event.target.value,
                                                )
                                            }
                                            placeholder={t(
                                                'organization_security.label_placeholder',
                                            )}
                                        />
                                    </div>

                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={() =>
                                            form.setData(
                                                'allowed_ip_ranges',
                                                form.data.allowed_ip_ranges.filter(
                                                    (_, position) =>
                                                        position !== index,
                                                ),
                                            )
                                        }
                                    >
                                        {t(
                                            'organization_security.remove_range',
                                        )}
                                    </Button>
                                </div>
                            ))}

                            <Button
                                type="button"
                                variant="outline"
                                disabled={
                                    form.data.allowed_ip_ranges.length >=
                                    MAX_RANGES
                                }
                                onClick={() =>
                                    form.setData('allowed_ip_ranges', [
                                        ...form.data.allowed_ip_ranges,
                                        { cidr: '', label: '' },
                                    ])
                                }
                                data-test="add-ip-range-button"
                            >
                                {t('organization_security.add_range')}
                            </Button>

                            <InputError
                                message={form.errors.allowed_ip_ranges}
                            />
                        </section>

                        <section className="space-y-4">
                            <h2 className="text-sm font-medium">
                                {t('organization_security.idle_heading')}
                            </h2>

                            <p className="text-sm text-muted-foreground">
                                {t('organization_security.idle_help').replace(
                                    ':lifetime',
                                    String(security.session_lifetime_minutes),
                                )}
                            </p>

                            <div className="grid max-w-40 gap-2">
                                <Label htmlFor="idle_timeout_minutes">
                                    {t('organization_security.idle_label')}
                                </Label>

                                <Input
                                    id="idle_timeout_minutes"
                                    type="number"
                                    min={security.idle_timeout_min}
                                    max={security.idle_timeout_max}
                                    value={form.data.idle_timeout_minutes}
                                    onChange={(event) =>
                                        form.setData(
                                            'idle_timeout_minutes',
                                            event.target.value,
                                        )
                                    }
                                />

                                <InputError
                                    message={form.errors.idle_timeout_minutes}
                                />
                            </div>
                        </section>

                        {(lockedOut || form.data.confirm_lockout) && (
                            <section
                                className="space-y-4 rounded-md border border-destructive/40 p-4"
                                data-test="lockout-confirmation"
                            >
                                <h2 className="text-sm font-medium">
                                    {t('organization_security.lockout_title')}
                                </h2>

                                <p className="text-sm text-muted-foreground">
                                    {t('organization_security.lockout_body')}
                                </p>

                                <div className="flex items-center space-x-3">
                                    <Checkbox
                                        id="confirm_lockout"
                                        checked={form.data.confirm_lockout}
                                        onCheckedChange={(checked) =>
                                            form.setData(
                                                'confirm_lockout',
                                                checked === true,
                                            )
                                        }
                                    />

                                    <Label htmlFor="confirm_lockout">
                                        {t(
                                            'organization_security.lockout_confirm',
                                        )}
                                    </Label>
                                </div>

                                {form.data.confirm_lockout && (
                                    <div className="grid gap-2">
                                        <Label htmlFor="password">
                                            {t(
                                                'organization_security.password_label',
                                            )}
                                        </Label>

                                        <PasswordInput
                                            id="password"
                                            value={form.data.password}
                                            onChange={(event) =>
                                                form.setData(
                                                    'password',
                                                    event.target.value,
                                                )
                                            }
                                            autoComplete="current-password"
                                        />

                                        <InputError
                                            message={form.errors.password}
                                        />
                                    </div>
                                )}
                            </section>
                        )}

                        <Button
                            type="submit"
                            disabled={form.processing}
                            data-test="update-organization-security-button"
                        >
                            {t('organization_security.save')}
                        </Button>
                    </form>

                    <TwoFactorPolicyForm security={security} />
                </div>
            </SettingsLayout>
        </AppLayout>
    );
}
