import { Head, Link } from '@inertiajs/react';
import { DataTable, dataTableColumns } from '@/components/data-table';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import AppLayout from '@/layouts/app-layout';
import SettingsLayout from '@/layouts/settings/layout';
import { useTranslate } from '@/lib/i18n';
import { index, show } from '@/routes/ai-proposal';
import type {
    AiConfirmToken,
    BreadcrumbItem,
    TypedResourceList,
} from '@/types';

type Props = {
    proposals: TypedResourceList<AiConfirmToken>;
};

const helper = dataTableColumns<AiConfirmToken>();

function StatusBadge({ status }: { status: AiConfirmToken['status'] }) {
    const t = useTranslate();

    return <Badge variant="outline">{t(`ai_proposals.${status}`)}</Badge>;
}

const columns = helper.columns([
    helper.accessor('summary', {
        header: 'Summary',
        meta: { sort: 'summary' },
        cell: (cell) => (
            <Link
                href={show(cell.row.original.id)}
                className="font-medium hover:underline"
            >
                {cell.getValue()}
            </Link>
        ),
    }),
    helper.accessor('status', {
        header: 'Status',
        cell: (cell) => <StatusBadge status={cell.getValue()} />,
    }),
    helper.accessor('proposed_by', {
        header: 'Proposed by',
    }),
    helper.accessor('created_at', {
        header: 'Raised',
        meta: { sort: 'created_at' },
    }),
]);

export default function Index({ proposals }: Props) {
    const t = useTranslate();

    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('ai_proposals.title'), href: index() },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('ai_proposals.title')} />

            <h1 className="sr-only">{t('ai_proposals.title')}</h1>

            <SettingsLayout>
                <div className="space-y-6">
                    <Heading
                        variant="small"
                        title={t('ai_proposals.title')}
                        description={t('ai_proposals.description')}
                    />

                    <DataTable<AiConfirmToken>
                        list={proposals}
                        columns={columns}
                        only={['proposals']}
                        label={t('ai_proposals.title')}
                        rowId={(proposal) => proposal.id}
                        emptyKey="ai-proposals"
                    />
                </div>
            </SettingsLayout>
        </AppLayout>
    );
}
