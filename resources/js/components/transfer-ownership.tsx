import { Form } from '@inertiajs/react';
import OrganizationOwnershipTransferController from '@/actions/App/Http/Controllers/OrganizationOwnershipTransferController';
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
 * An owner hands the owner role to one active member and becomes an admin. The
 * password is asked again because the change cannot be undone by the old owner.
 */
export default function TransferOwnership({
    membershipId,
    name,
}: {
    membershipId: string;
    name: string;
}) {
    const t = useTranslate();

    return (
        <Dialog>
            <DialogTrigger
                render={
                    <Button
                        variant="outline"
                        size="sm"
                        data-test={`transfer-${membershipId}`}
                    />
                }
            >
                {t('membership_lifecycle.transfer.button')}
            </DialogTrigger>
            <DialogContent>
                <DialogTitle>
                    {t('membership_lifecycle.transfer.title')} {name}
                </DialogTitle>
                <DialogDescription>
                    {t('membership_lifecycle.transfer.description')}
                </DialogDescription>

                <Form
                    {...OrganizationOwnershipTransferController.store.form()}
                    options={{ preserveScroll: true }}
                    resetOnSuccess
                    className="space-y-6"
                >
                    {({ processing, errors }) => (
                        <>
                            <input
                                type="hidden"
                                name="membership"
                                value={membershipId}
                            />
                            <div className="grid gap-2">
                                <Label
                                    htmlFor={`transfer-password-${membershipId}`}
                                    className="sr-only"
                                >
                                    {t('membership_lifecycle.password')}
                                </Label>
                                <PasswordInput
                                    id={`transfer-password-${membershipId}`}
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
                                    data-test="confirm-transfer-ownership-button"
                                >
                                    {t('membership_lifecycle.transfer.confirm')}
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}
