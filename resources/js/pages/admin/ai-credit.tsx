import { Head, Link, router, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { SearchableSelect } from '@/components/searchable-select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { useTranslate } from '@/lib/i18n';
import { index, pages } from '@/routes/admin';
import { store } from '@/routes/admin/ai-credits';
import type { BreadcrumbItem } from '@/types';

type Props = {
    search: string;
    organizations: { id: string; name: string }[];
    maxMicros: number;
};

export default function AiCredit({ organizations, maxMicros }: Props) {
    const t = useTranslate();
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Admin', href: index() },
        {
            title: t('credits.grant_title'),
            href: pages({ page: 'organizations' }),
        },
    ];

    const form = useForm('post', store.url(), {
        organization_id: '',
        micros: '',
        reason: '',
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.submit();
    };

    const searchOrganizations = (term: string) =>
        router.reload({
            data: { search: term },
            only: ['search', 'organizations'],
        });

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('credits.grant_title')} />

            <h1 className="sr-only">{t('credits.grant_title')}</h1>

            <form onSubmit={submit} className="max-w-xl space-y-6 p-4">
                <Heading title={t('credits.grant_title')} />

                <div className="grid gap-2">
                    <Label htmlFor="organization_id">
                        {t('credits.organization_field')}
                    </Label>
                    <SearchableSelect
                        id="organization_id"
                        name="organization_id"
                        required
                        options={organizations.map((organization) => ({
                            value: organization.id,
                            label: organization.name,
                        }))}
                        value={form.data.organization_id}
                        onChange={(value) =>
                            form.setData('organization_id', value)
                        }
                        onSearch={searchOrganizations}
                        onBlur={() => form.validate('organization_id')}
                        placeholder={t('credits.organization_choose')}
                        emptyLabel={t('credits.organization_none')}
                    />
                    <InputError message={form.errors.organization_id} />
                </div>

                <div className="grid gap-2">
                    <Label htmlFor="micros">{t('credits.amount_field')}</Label>
                    <Input
                        id="micros"
                        name="micros"
                        type="number"
                        min={1}
                        max={maxMicros}
                        required
                        value={form.data.micros}
                        onChange={(event) =>
                            form.setData('micros', event.target.value)
                        }
                        onBlur={() => form.validate('micros')}
                    />
                    <InputError message={form.errors.micros} />
                </div>

                <div className="grid gap-2">
                    <Label htmlFor="reason">{t('credits.reason_field')}</Label>
                    <Input
                        id="reason"
                        name="reason"
                        required
                        value={form.data.reason}
                        onChange={(event) =>
                            form.setData('reason', event.target.value)
                        }
                        onBlur={() => form.validate('reason')}
                    />
                    <InputError message={form.errors.reason} />
                </div>

                <div className="flex items-center gap-3">
                    <Button type="submit" disabled={form.processing}>
                        {t('credits.grant_submit')}
                    </Button>

                    <Button
                        variant="ghost"
                        render={
                            <Link href={pages({ page: 'organizations' })} />
                        }
                    >
                        {t('credits.cancel')}
                    </Button>
                </div>
            </form>
        </AppLayout>
    );
}
