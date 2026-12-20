import { Form } from '@inertiajs/react';
import OrganizationLeaveController from '@/actions/App/Http/Controllers/OrganizationLeaveController';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { useTranslate } from '@/lib/i18n';

/**
 * A member leaves on their own. The server refuses the last owner and a
 * personal organization, and the error shows under the password field.
 */
export default function LeaveOrganization() {
    const t = useTranslate();

    return (
        <Dialog>
            <DialogTrigger
                render={
                    <Button
                        variant="outline"
                        size="sm"
                        data-test="leave-organization-button"
                    />
                }
            >
                {t('membership_lifecycle.leave.button')}
            </DialogTrigger>
            <DialogContent>
                <DialogTitle>
                    {t('membership_lifecycle.leave.title')}
                </DialogTitle>
                <DialogDescription>
                    {t('membership_lifecycle.leave.description')}
                </DialogDescription>

                <Form
                    {...OrganizationLeaveController.store.form()}
                    options={{ preserveScroll: true }}
                    resetOnSuccess
                    className="space-y-6"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-2">
                                <Label
                                    htmlFor="leave-password"
                                    className="sr-only"
                                >
                                    {t('membership_lifecycle.password')}
                                </Label>
                                <PasswordInput
                                    id="leave-password"
                                    name="password"
                                    placeholder={t(
                                        'membership_lifecycle.password',
                                    )}
                                    autoComplete="current-password"
                                />
                                <InputError
                                    message={
                                        errors.password ?? errors.membership
                                    }
                                />
                            </div>

                            <DialogFooter className="gap-2">
                                <DialogClose
                                    render={<Button variant="secondary" />}
                                >
                                    {t('membership_lifecycle.cancel')}
                                </DialogClose>
                                <Button
                                    variant="destructive"
                                    type="submit"
                                    disabled={processing}
                                    data-test="confirm-leave-organization-button"
                                >
                                    {t('membership_lifecycle.leave.confirm')}
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}
