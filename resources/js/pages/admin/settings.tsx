import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { useTranslate } from '@/lib/i18n';
import { index } from '@/routes/admin';
import { update } from '@/routes/admin/settings';
import type { BreadcrumbItem, PlatformSettings } from '@/types';

type Props = {
    settings: PlatformSettings;
};

const selectClass =
    'border-input bg-background h-9 w-full rounded-md border px-3 text-sm';

const signupModes = [
    ['open', 'platform_settings.signup_open'],
    ['invite_only', 'platform_settings.signup_invite_only'],
    ['waitlist', 'platform_settings.signup_waitlist'],
] as const;

export default function Settings({ settings }: Props) {
    const t = useTranslate();

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Admin', href: index() },
        { title: t('platform_settings.title'), href: update.url() },
    ];

    const form = useForm('patch', update.url(), {
        signup_mode: settings.signup_mode as string,
        ai_kill_switch: settings.ai_kill_switch,
        allowed_email_senders: settings.allowed_email_senders,
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.submit();
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('platform_settings.title')} />

            <h1 className="sr-only">{t('platform_settings.title')}</h1>

            <form onSubmit={submit} className="max-w-xl space-y-6 p-4">
                <Heading title={t('platform_settings.title')} />

                <div className="grid gap-2">
                    <Label htmlFor="signup_mode">
                        {t('platform_settings.signup_mode')}
                    </Label>
                    <select
                        id="signup_mode"
                        name="signup_mode"
                        className={selectClass}
                        value={form.data.signup_mode}
                        onChange={(event) =>
                            form.setData('signup_mode', event.target.value)
                        }
                    >
                        {signupModes.map(([value, label]) => (
                            <option key={value} value={value}>
                                {t(label)}
                            </option>
                        ))}
                    </select>
                    <InputError message={form.errors.signup_mode} />
                </div>

                <div className="grid gap-2">
                    <div className="flex items-center gap-2">
                        <input
                            id="ai_kill_switch"
                            name="ai_kill_switch"
                            type="checkbox"
                            checked={form.data.ai_kill_switch}
                            onChange={(event) =>
                                form.setData(
                                    'ai_kill_switch',
                                    event.target.checked,
                                )
                            }
                        />
                        <Label htmlFor="ai_kill_switch">
                            {t('platform_settings.ai_kill_switch')}
                        </Label>
                    </div>
                    <p className="text-sm text-muted-foreground">
                        {t('platform_settings.ai_kill_switch_help')}
                    </p>
                    <InputError message={form.errors.ai_kill_switch} />
                </div>

                <div className="grid gap-2">
                    <Label htmlFor="allowed_email_senders">
                        {t('email_blocking.allowed_senders')}
                    </Label>
                    <textarea
                        id="allowed_email_senders"
                        name="allowed_email_senders"
                        rows={5}
                        className="w-full rounded-md border border-input bg-background px-3 py-2 text-sm"
                        value={form.data.allowed_email_senders}
                        onChange={(event) =>
                            form.setData(
                                'allowed_email_senders',
                                event.target.value,
                            )
                        }
                    />
                    <p className="text-sm text-muted-foreground">
                        {t('email_blocking.allowed_senders_help')}
                    </p>
                    <InputError message={form.errors.allowed_email_senders} />
                </div>

                <div className="flex items-center gap-3">
                    <Button type="submit" disabled={form.processing}>
                        {t('platform_settings.save')}
                    </Button>
                    <Button variant="ghost" render={<Link href={index()} />}>
                        {t('credits.cancel')}
                    </Button>
                </div>
            </form>
        </AppLayout>
    );
}
