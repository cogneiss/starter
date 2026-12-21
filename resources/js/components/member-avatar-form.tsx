import { router, usePage } from '@inertiajs/react';
import { useRef, useState } from 'react';
import MemberAvatarController from '@/actions/App/Http/Controllers/MemberAvatarController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import PlanUpgradeNotice from '@/components/plan-upgrade-notice';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import { useAuthUser } from '@/hooks/use-auth-user';
import { useInitials } from '@/hooks/use-initials';
import { useTranslate } from '@/lib/i18n';

export default function MemberAvatarForm({
    planGated,
}: {
    planGated: boolean;
}) {
    const t = useTranslate();
    const user = useAuthUser();
    const getInitials = useInitials();
    const { organization, memberAvatarUrl, errors } = usePage().props;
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
            MemberAvatarController.store.url(),
            { avatar: file },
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
        <div className="space-y-6" data-test="member-avatar-form">
            <Heading
                variant="small"
                title={t('member_avatar.heading')}
                description={t('member_avatar.help')}
            />

            {planGated && <PlanUpgradeNotice feature="media_library" />}

            <div className="flex items-center gap-4">
                <Avatar className="size-16 rounded-full">
                    {memberAvatarUrl !== null && (
                        <AvatarImage src={memberAvatarUrl} alt={user.name} />
                    )}
                    <AvatarFallback>{getInitials(user.name)}</AvatarFallback>
                </Avatar>

                <input
                    ref={input}
                    type="file"
                    name="avatar"
                    accept="image/png,image/jpeg,image/webp"
                    className="sr-only"
                    aria-label={t('member_avatar.upload')}
                    onChange={(event) => upload(event.target.files?.[0])}
                    data-test="member-avatar-input"
                />

                <Button
                    type="button"
                    variant="outline"
                    disabled={processing || planGated}
                    onClick={() => input.current?.click()}
                    data-test="member-avatar-upload-button"
                >
                    {t('member_avatar.upload')}
                </Button>

                {memberAvatarUrl !== null && (
                    <Button
                        type="button"
                        variant="ghost"
                        disabled={processing}
                        onClick={() =>
                            router.delete(
                                MemberAvatarController.destroy.url(),
                                { preserveScroll: true },
                            )
                        }
                        data-test="member-avatar-remove-button"
                    >
                        {t('member_avatar.remove')}
                    </Button>
                )}
            </div>

            <InputError message={errors.avatar} />
        </div>
    );
}
