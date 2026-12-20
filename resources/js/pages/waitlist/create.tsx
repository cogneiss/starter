import { Form, Head } from '@inertiajs/react';
import FormFrictionFields, {
    type Friction,
} from '@/components/form-friction-fields';
import InputError from '@/components/input-error';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import AuthLayout from '@/layouts/auth-layout';
import { useTranslate } from '@/lib/i18n';
import { login } from '@/routes';
import { store } from '@/routes/waitlist';

export default function Waitlist({
    status,
    friction,
}: {
    status?: string;
    friction: Friction;
}) {
    const t = useTranslate();

    return (
        <AuthLayout
            title={t('waitlist.title')}
            description={t('waitlist.description')}
        >
            <Head title={t('waitlist.title')} />

            {status && (
                <div
                    className="mb-4 text-center text-sm font-medium text-green-600"
                    data-test="waitlist-thanks"
                >
                    {status}
                </div>
            )}

            <Form
                {...store.form()}
                resetOnSuccess
                disableWhileProcessing
                className="flex flex-col gap-6"
            >
                {({ processing, errors }) => (
                    <>
                        <FormFrictionFields friction={friction} />
                        <div className="grid gap-2">
                            <Label htmlFor="name">{t('waitlist.name')}</Label>
                            <Input
                                id="name"
                                type="text"
                                name="name"
                                autoComplete="name"
                            />
                            <InputError message={errors.name} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="email">{t('waitlist.email')}</Label>
                            <Input
                                id="email"
                                type="email"
                                name="email"
                                required
                                autoComplete="email"
                                placeholder="email@example.com"
                            />
                            <InputError message={errors.email} />
                        </div>
                        <Button
                            type="submit"
                            className="w-full"
                            data-test="waitlist-submit"
                        >
                            {processing && <Spinner />}
                            {t('waitlist.submit')}
                        </Button>
                        <div className="text-center text-sm text-muted-foreground">
                            <TextLink href={login()}>Log in</TextLink>
                        </div>
                    </>
                )}
            </Form>
        </AuthLayout>
    );
}
