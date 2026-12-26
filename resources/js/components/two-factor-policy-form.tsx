import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import OrganizationTwoFactorPolicyController from '@/actions/App/Http/Controllers/OrganizationTwoFactorPolicyController';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTranslate } from '@/lib/i18n';
import type { OrganizationSecurity } from '@/types';

export function TwoFactorPolicyForm({
    security,
}: {
    security: OrganizationSecurity;
}) {
    const t = useTranslate();

    const form = useForm(
        'patch',
        OrganizationTwoFactorPolicyController.update().url,
        {
            role_ids: security.two_factor_roles
                .filter((role) => role.required)
                .map((role) => role.id),
            grace_days: String(security.two_factor_grace_days),
        },
    );

    const toggle = (id: number, checked: boolean) =>
        form.setData(
            'role_ids',
            checked
                ? [...form.data.role_ids, id]
                : form.data.role_ids.filter((roleId) => roleId !== id),
        );

    const submit = (event: FormEvent) => {
        event.preventDefault();

        form.submit({ preserveScroll: true });
    };

    return (
        <form
            onSubmit={submit}
            className="space-y-4"
            data-test="two-factor-policy-form"
        >
            <h2 className="text-sm font-medium">
                {t('two_factor_policy.heading')}
            </h2>

            <p className="text-sm text-muted-foreground">
                {t('two_factor_policy.help')}
            </p>

            {security.two_factor_required_for_all && (
                <p className="text-sm text-muted-foreground">
                    {t('two_factor_policy.required_for_all')}
                </p>
            )}

            <fieldset className="space-y-2">
                <legend className="text-sm">
                    {t('two_factor_policy.roles_legend')}
                </legend>

                {security.two_factor_roles.map((role) => (
                    <div key={role.id} className="flex items-center space-x-3">
                        <Checkbox
                            id={`two-factor-role-${role.id}`}
                            checked={form.data.role_ids.includes(role.id)}
                            onCheckedChange={(checked) =>
                                toggle(role.id, checked === true)
                            }
                        />

                        <Label htmlFor={`two-factor-role-${role.id}`}>
                            {role.name}
                        </Label>
                    </div>
                ))}

                <InputError message={form.errors.role_ids} />
            </fieldset>

            <div className="grid max-w-40 gap-2">
                <Label htmlFor="grace_days">
                    {t('two_factor_policy.days_label')}
                </Label>

                <Input
                    id="grace_days"
                    type="number"
                    min={0}
                    max={90}
                    value={form.data.grace_days}
                    onChange={(event) =>
                        form.setData('grace_days', event.target.value)
                    }
                />

                <InputError message={form.errors.grace_days} />
            </div>

            <Button type="submit" disabled={form.processing}>
                {t('two_factor_policy.save')}
            </Button>
        </form>
    );
}
