import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useUnsavedChanges } from '@/hooks/use-unsaved-changes';
import AppLayout from '@/layouts/app-layout';
import SettingsLayout from '@/layouts/settings/layout';
import { useTranslate } from '@/lib/i18n';
import { index, store, update } from '@/routes/organization-role';
import type {
    BreadcrumbItem,
    OrganizationRole,
    PermissionGroup,
} from '@/types';

export default function EditRole({
    role,
    groups,
}: {
    role: OrganizationRole | null;
    groups: PermissionGroup[];
}) {
    const t = useTranslate();

    const editable = role === null || role.editable;

    const title =
        role === null
            ? t('organization_roles.create_title')
            : editable
              ? t('organization_roles.edit_title')
              : t('organization_roles.view_title');

    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('organization_roles.title'), href: index() },
        { title, href: index() },
    ];

    const form = useForm(
        role === null ? 'post' : 'patch',
        role === null ? store().url : update({ role: role.id }).url,
        {
            name: role?.name ?? '',
            permissions: role?.permissions ?? ([] as string[]),
        },
    );

    useUnsavedChanges(form.isDirty);

    const toggle = (name: string, checked: boolean) => {
        form.setData(
            'permissions',
            checked
                ? [...form.data.permissions, name]
                : form.data.permissions.filter((item) => item !== name),
        );
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();

        form.submit({ preserveScroll: true });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={title} />

            <h1 className="sr-only">{title}</h1>

            <SettingsLayout>
                <div className="space-y-6">
                    <Heading
                        variant="small"
                        title={title}
                        description={
                            editable
                                ? t('organization_roles.permissions_hint')
                                : t('organization_roles.protected_note')
                        }
                    />

                    <form onSubmit={submit} className="space-y-6">
                        <div className="grid gap-2">
                            <Label htmlFor="name">
                                {t('organization_roles.name')}
                            </Label>

                            <Input
                                id="name"
                                name="name"
                                value={form.data.name}
                                placeholder={t(
                                    'organization_roles.name_placeholder',
                                )}
                                onChange={(event) =>
                                    form.setData('name', event.target.value)
                                }
                                disabled={!editable}
                                required
                            />

                            <InputError message={form.errors.name} />
                        </div>

                        <fieldset className="space-y-4">
                            <legend className="text-sm font-medium">
                                {t('organization_roles.permissions')}
                            </legend>

                            {groups.map((group) => (
                                <div key={group.group} className="space-y-2">
                                    <h2 className="text-sm font-semibold">
                                        {group.group}
                                    </h2>

                                    {group.permissions.map((permission) => {
                                        const id = `permission-${permission.name}`;

                                        return (
                                            <div
                                                key={permission.name}
                                                className="flex items-start gap-3"
                                            >
                                                <Checkbox
                                                    id={id}
                                                    checked={form.data.permissions.includes(
                                                        permission.name,
                                                    )}
                                                    disabled={
                                                        !editable ||
                                                        !permission.grantable
                                                    }
                                                    onCheckedChange={(
                                                        checked,
                                                    ) =>
                                                        toggle(
                                                            permission.name,
                                                            checked === true,
                                                        )
                                                    }
                                                    data-test={id}
                                                />

                                                <Label
                                                    htmlFor={id}
                                                    className="grid gap-0.5 font-normal"
                                                >
                                                    <span>
                                                        {permission.label}
                                                    </span>
                                                    <span className="text-xs text-muted-foreground">
                                                        {permission.description}
                                                    </span>
                                                </Label>
                                            </div>
                                        );
                                    })}
                                </div>
                            ))}

                            <InputError message={form.errors.permissions} />
                        </fieldset>

                        <div className="flex gap-2">
                            {editable && (
                                <Button
                                    type="submit"
                                    disabled={form.processing}
                                    data-test="save-role-button"
                                >
                                    {t('organization_roles.save')}
                                </Button>
                            )}

                            <Button
                                render={<Link href={index()} />}
                                variant="secondary"
                                data-test="cancel-role-link"
                            >
                                {t('organization_roles.cancel')}
                            </Button>
                        </div>
                    </form>
                </div>
            </SettingsLayout>
        </AppLayout>
    );
}
