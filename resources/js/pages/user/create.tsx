import { Form, Head } from '@inertiajs/react';
import FormFrictionFields, {
    type Friction,
} from '@/components/form-friction-fields';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import AuthLayout from '@/layouts/auth-layout';
import { useTranslate } from '@/lib/i18n';
import { login } from '@/routes';
import { show as legal } from '@/routes/legal';
import { store } from '@/routes/register';
import { create as waitlist } from '@/routes/waitlist';

export default function Register({
    friction,
    passwordRules,
    signupMode,
    email,
    expires,
    signature,
    invitation,
}: {
    friction: Friction;
    passwordRules: string;
    signupMode: string;
    email: string;
    expires: string;
    signature: string;
    invitation: string;
}) {
    const t = useTranslate();

    return (
        <AuthLayout
            title="Create an account"
            description="Enter your details below to create your account"
        >
            <Head title="Register" />
            {signupMode === 'waitlist' && (
                <p className="text-center text-sm text-muted-foreground">
                    <TextLink href={waitlist()}>
                        {t('waitlist.closed_link')}
                    </TextLink>
                </p>
            )}
            {signupMode === 'invite_only' && (
                <p className="text-center text-sm text-muted-foreground">
                    {t('waitlist.invite_only_note')}
                </p>
            )}
            <Form
                {...store.form()}
                resetOnSuccess={['password', 'password_confirmation']}
                disableWhileProcessing
                className="flex flex-col gap-6"
            >
                {({ processing, errors }) => (
                    <>
                        <FormFrictionFields friction={friction} />
                        {signature !== '' && (
                            <>
                                <input
                                    type="hidden"
                                    name="expires"
                                    value={expires}
                                />
                                <input
                                    type="hidden"
                                    name="signature"
                                    value={signature}
                                />
                            </>
                        )}
                        {invitation !== '' && (
                            <input
                                type="hidden"
                                name="invitation"
                                value={invitation}
                            />
                        )}
                        <div className="grid gap-6">
                            <div className="grid gap-2">
                                <Label htmlFor="name">Name</Label>
                                <Input
                                    id="name"
                                    type="text"
                                    required
                                    autoFocus
                                    autoComplete="name"
                                    name="name"
                                    placeholder="Full name"
                                />
                                <InputError
                                    message={errors.name}
                                    className="mt-2"
                                />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="email">Email address</Label>
                                <Input
                                    id="email"
                                    type="email"
                                    required
                                    autoComplete="email"
                                    name="email"
                                    defaultValue={email}
                                    placeholder="email@example.com"
                                />
                                <InputError message={errors.email} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="password">Password</Label>
                                <PasswordInput
                                    id="password"
                                    required
                                    autoComplete="new-password"
                                    name="password"
                                    passwordrules={passwordRules}
                                    placeholder="Password"
                                />
                                <InputError message={errors.password} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="password_confirmation">
                                    Confirm password
                                </Label>
                                <PasswordInput
                                    id="password_confirmation"
                                    required
                                    autoComplete="new-password"
                                    name="password_confirmation"
                                    passwordrules={passwordRules}
                                    placeholder="Confirm password"
                                />
                                <InputError
                                    message={errors.password_confirmation}
                                />
                            </div>

                            <div className="grid gap-2">
                                <div className="flex items-start gap-3">
                                    <Checkbox
                                        id="terms"
                                        name="terms"
                                        required
                                        data-test="accept-terms"
                                    />
                                    <Label
                                        htmlFor="terms"
                                        className="text-sm font-normal"
                                    >
                                        {t('legal.accept_before')}{' '}
                                        <a
                                            href={legal.url('terms')}
                                            target="_blank"
                                            rel="noopener"
                                            className="underline underline-offset-4"
                                        >
                                            {t('legal.terms')}
                                        </a>{' '}
                                        {t('legal.accept_middle')}{' '}
                                        <a
                                            href={legal.url('privacy')}
                                            target="_blank"
                                            rel="noopener"
                                            className="underline underline-offset-4"
                                        >
                                            {t('legal.privacy')}
                                        </a>
                                        {t('legal.accept_after') !== '' &&
                                            ` ${t('legal.accept_after')}`}
                                        .
                                    </Label>
                                </div>
                                <InputError message={errors.terms} />
                            </div>

                            <Button
                                type="submit"
                                className="mt-2 w-full"
                                data-test="register-user-button"
                            >
                                {processing && <Spinner />}
                                Create account
                            </Button>
                        </div>

                        <div className="text-center text-sm text-muted-foreground">
                            Already have an account?{' '}
                            <TextLink href={login()}>Log in</TextLink>
                        </div>
                    </>
                )}
            </Form>
        </AuthLayout>
    );
}
