import { router, usePage } from '@inertiajs/react';
import { useRef, useState } from 'react';
import OrganizationLogoController from '@/actions/App/Http/Controllers/OrganizationLogoController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import { useInitials } from '@/hooks/use-initials';
import { useTranslate } from '@/lib/i18n';
import type { Organization } from '@/types';

export function OrganizationAvatar({
    organization,
    className,
}: {
    organization: Organization;
    className?: string;
}) {
    const getInitials = useInitials();

    return (
        <Avatar className={className}>
            {organization.logo_url !== null && (
                <AvatarImage
                    src={organization.logo_url}
                    alt={organization.name}
                />
            )}
            <AvatarFallback className="rounded-md">
                {getInitials(organization.name)}
            </AvatarFallback>
        </Avatar>
    );
}

export default function OrganizationLogoForm() {
    const t = useTranslate();
    const { organization, errors } = usePage().props;
    const input = useRef<HTMLInputElement>(null);
    const [processing, setProcessing] = useState(false);

    if (organization === null) {
        return null;
    }

    const upload = (file: File | undefined) => {
        if (file === undefined) {
            return;
        }

        router.post(
            OrganizationLogoController.store.url(),
            { logo: file },
            {
                forceFormData: true,
                preserveScroll: true,
                onStart: () => setProcessing(true),
                onFinish: () => {
                    setProcessing(false);

                    if (input.current !== null) {
                        input.current.value = '';
                    }
                },
            },
        );
    };

    return (
        <div className="space-y-6" data-test="organization-logo-form">
            <Heading
                variant="small"
                title={t('organization_logo.heading')}
                description={t('organization_logo.help')}
            />

            <div className="flex items-center gap-4">
                <OrganizationAvatar
                    organization={organization}
                    className="size-16 rounded-md"
                />

                <input
                    ref={input}
                    type="file"
                    name="logo"
                    accept="image/png,image/jpeg,image/webp"
                    className="sr-only"
                    aria-label={t('organization_logo.upload')}
                    onChange={(event) => upload(event.target.files?.[0])}
                    data-test="organization-logo-input"
                />

                <Button
                    type="button"
                    variant="outline"
                    disabled={processing}
                    onClick={() => input.current?.click()}
                    data-test="organization-logo-upload-button"
                >
                    {t('organization_logo.upload')}
                </Button>

                {organization.logo_url !== null && (
                    <Button
                        type="button"
                        variant="ghost"
                        disabled={processing}
                        onClick={() =>
                            router.delete(
                                OrganizationLogoController.destroy.url(),
                                { preserveScroll: true },
                            )
                        }
                        data-test="organization-logo-remove-button"
                    >
                        {t('organization_logo.remove')}
                    </Button>
                )}
            </div>

            <InputError message={errors.logo} />
        </div>
    );
}
