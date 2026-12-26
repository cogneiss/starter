import { Form } from '@inertiajs/react';
import PhoneCodeController from '@/actions/App/Http/Controllers/PhoneCodeController';
import PhoneVerificationController from '@/actions/App/Http/Controllers/PhoneVerificationController';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTranslate } from '@/lib/i18n';
import type { PhoneVerification as PhoneVerificationState } from '@/types/generated';

export default function PhoneVerification({
    verification,
}: {
    verification: PhoneVerificationState;
}) {
    const t = useTranslate();

    if (verification.verified) {
        return (
            <div data-test="phone-verification">
                <Badge data-test="phone-verified">{t('phone.verified')}</Badge>
            </div>
        );
    }

    return (
        <div className="space-y-4" data-test="phone-verification">
            {!verification.code_pending && (
                <p className="text-sm text-muted-foreground">
                    {t('phone.verify_help')}
                </p>
            )}

            {verification.code_pending && (
                <Form
                    {...PhoneVerificationController.store.form()}
                    options={{ preserveScroll: true }}
                    resetOnSuccess
                    className="grid gap-2"
                >
                    {({ processing, errors }) => (
                        <>
                            <Label htmlFor="phone-code">
                                {t('phone.code_label')}
                            </Label>

                            <Input
                                id="phone-code"
                                name="code"
                                inputMode="numeric"
                                autoComplete="one-time-code"
                                maxLength={6}
                                required
                                data-test="phone-code-input"
                            />

                            <InputError message={errors.code} />

                            <div>
                                <Button
                                    type="submit"
                                    disabled={processing}
                                    data-test="phone-verify"
                                >
                                    {t('phone.verify')}
                                </Button>
                            </div>
                        </>
                    )}
                </Form>
            )}

            <Form
                {...PhoneCodeController.store.form()}
                options={{ preserveScroll: true }}
            >
                {({ processing, errors }) => (
                    <div className="grid gap-2">
                        <div>
                            <Button
                                type="submit"
                                variant="secondary"
                                disabled={processing}
                                data-test="phone-send-code"
                            >
                                {verification.code_pending
                                    ? t('phone.resend')
                                    : t('phone.send_code')}
                            </Button>
                        </div>

                        <InputError message={errors.phone} />
                    </div>
                )}
            </Form>
        </div>
    );
}
