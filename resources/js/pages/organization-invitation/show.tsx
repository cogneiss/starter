import { Form, Head } from '@inertiajs/react';
import OrganizationInvitationAcceptanceController from '@/actions/App/Http/Controllers/OrganizationInvitationAcceptanceController';
import FormFrictionFields, {
    type Friction,
} from '@/components/form-friction-fields';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import AuthLayout from '@/layouts/auth-layout';
import { useTranslate } from '@/lib/i18n';
import { register } from '@/routes';

type Props = {
    token: string;
    friction: Friction;
    email?: string | null;
    organization?: string | null;
    role?: string | null;
    pending?: boolean;
    hasAccount?: boolean;
};

export default function Show({
    token,
    friction,
    email = null,
    organization = null,
    role = null,
    pending = false,
    hasAccount = false,
}: Props) {
    const t = useTranslate();

    if (!pending) {
        return (
            <AuthLayout
                title="Invitation unavailable"
                description="This invitation has expired or has already been used."
            >
                <Head title="Invitation unavailable" />

                <p className="text-sm text-muted-foreground">
                    Ask whoever invited you to send a new invitation.
                </p>
            </AuthLayout>
        );
    }

    return (
        <AuthLayout
            title={`Join ${organization}`}
            description={`You were invited as a ${role}.`}
        >
            <Head title="Accept invitation" />

            <p className="text-sm text-muted-foreground">
                This invitation was sent to {email}.
            </p>

            {!hasAccount && (
                <p className="text-sm text-muted-foreground">
                    <TextLink
                        href={register({ query: { invitation: token } })}
                        data-test="invitation-create-account"
                    >
                        {t('invitation.create_account')}
                    </TextLink>
                </p>
            )}

            <Form
                {...OrganizationInvitationAcceptanceController.update.form(
                    token,
                )}
            >
                {({ processing }) => (
                    <>
                        <FormFrictionFields friction={friction} />
                        <Button
                            type="submit"
                            className="mt-4 w-full"
                            disabled={processing}
                            data-test="accept-invitation-button"
                        >
                            Accept invitation
                        </Button>
                    </>
                )}
            </Form>
        </AuthLayout>
    );
}
