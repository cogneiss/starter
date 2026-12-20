import { Head, Link, router } from '@inertiajs/react';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import SettingsLayout from '@/layouts/settings/layout';
import { useTranslate } from '@/lib/i18n';
import { store } from '@/routes/ai-confirm';
import { index, show } from '@/routes/ai-proposal';
import type {
    AiConfirmToken,
    AiProposalRunEntry,
    BreadcrumbItem,
} from '@/types';

type Props = {
    proposal: AiConfirmToken;
    run: AiProposalRunEntry[];
};

export default function Show({ proposal, run }: Props) {
    const t = useTranslate();

    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('ai_proposals.title'), href: index() },
        { title: proposal.summary, href: show(proposal.id) },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('ai_proposals.title')} />

            <h1 className="sr-only">{t('ai_proposals.title')}</h1>

            <SettingsLayout>
                <div className="space-y-6" data-test="ai-proposal">
                    <Heading
                        variant="small"
                        title={proposal.summary}
                        description={proposal.action}
                    />

                    <dl className="grid grid-cols-[auto_1fr] gap-x-6 gap-y-2 text-sm">
                        <dt className="text-muted-foreground">
                            {t('ai_proposals.status')}
                        </dt>
                        <dd>
                            <Badge variant="outline">
                                {t(`ai_proposals.${proposal.status}`)}
                            </Badge>
                        </dd>
                        <dt className="text-muted-foreground">
                            {t('ai_proposals.proposed_by')}
                        </dt>
                        <dd>{proposal.proposed_by}</dd>
                        <dt className="text-muted-foreground">
                            {t('ai_proposals.raised')}
                        </dt>
                        <dd>
                            {new Date(proposal.created_at).toLocaleString()}
                        </dd>
                        <dt className="text-muted-foreground">
                            {t('ai_proposals.expires')}
                        </dt>
                        <dd>
                            {new Date(proposal.expires_at).toLocaleString()}
                        </dd>
                    </dl>

                    {proposal.can_confirm ? (
                        <Button
                            type="button"
                            size="sm"
                            onClick={() => router.post(store(proposal.id).url)}
                            data-test="ai-proposal-confirm"
                        >
                            {t('ai_proposals.confirm')}
                        </Button>
                    ) : (
                        proposal.status === 'pending' && (
                            <p className="text-sm text-muted-foreground">
                                {t('ai_proposals.read_only')}
                            </p>
                        )
                    )}

                    <div className="space-y-2">
                        <h2 className="text-sm font-medium">
                            {t('ai_proposals.run_title')}
                        </h2>

                        {run.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                {t('ai_proposals.run_empty')}
                            </p>
                        ) : (
                            <ul className="divide-y rounded-md border text-sm">
                                {run.map((entry) => (
                                    <li
                                        key={entry.id}
                                        className="flex items-center justify-between gap-4 px-3 py-2"
                                    >
                                        <span>
                                            {entry.agent}
                                            {entry.tool_calls.length > 0 &&
                                                ` · ${entry.tool_calls.join(', ')}`}
                                        </span>
                                        <span className="text-muted-foreground">
                                            {entry.status}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </div>

                    <Button
                        size="sm"
                        variant="ghost"
                        render={<Link href={index()} />}
                    >
                        {t('ai_proposals.back')}
                    </Button>
                </div>
            </SettingsLayout>
        </AppLayout>
    );
}
