import { Link, router } from '@inertiajs/react';
import OrganizationController from '@/actions/App/Http/Controllers/OrganizationController';
import { useConfirm } from '@/components/confirm-dialog';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { useTranslate } from '@/lib/i18n';
import { index } from '@/routes/organization-archived';

export default function ArchiveOrganization() {
    const t = useTranslate();
    const confirm = useConfirm();

    async function archive() {
        const confirmed = await confirm({
            title: t('organization_archive.title'),
            description: t('organization_archive.description'),
            confirmLabel: t('organization_archive.confirm'),
            cancelLabel: t('organization_archive.cancel'),
            intent: 'destructive',
        });

        if (confirmed) {
            router.delete(OrganizationController.destroy.url());
        }
    }

    return (
        <div className="space-y-6" data-test="archive-organization">
            <Heading
                variant="small"
                title={t('organization_archive.heading')}
                description={t('organization_archive.summary')}
            />

            <div className="flex items-center gap-4">
                <Button
                    type="button"
                    variant="destructive"
                    data-test="archive-organization-button"
                    onClick={() => void archive()}
                >
                    {t('organization_archive.button')}
                </Button>

                <Link
                    href={index()}
                    className="text-sm underline underline-offset-4"
                >
                    {t('organization_archive.view_archived')}
                </Link>
            </div>
        </div>
    );
}
