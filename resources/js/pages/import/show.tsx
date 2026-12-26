import { Head, Link, router } from '@inertiajs/react';
import ImportController from '@/actions/App/Http/Controllers/ImportController';
import ImportErrorReportController from '@/actions/App/Http/Controllers/ImportErrorReportController';
import ImportRetryController from '@/actions/App/Http/Controllers/ImportRetryController';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { Progress, ProgressLabel } from '@/components/ui/progress';
import { usePollWhile } from '@/hooks/use-poll-while';
import AppLayout from '@/layouts/app-layout';
import SettingsLayout from '@/layouts/settings/layout';
import { useTranslate } from '@/lib/i18n';
import { show } from '@/routes/import';
import type { BreadcrumbItem } from '@/types';

type Failure = {
    line_number: number;
    data: Record<string, string>;
    errors: string[];
};

type Props = {
    batch: {
        id: string;
        import: string;
        status: string;
        total: number;
        imported: number;
        failed: number;
        pending: number;
    };
    failures: Failure[];
};

const FAILURES_SHOWN = 200;

export default function Show({ batch, failures }: Props) {
    const t = useTranslate();
    const isPending = batch.status === 'pending';

    usePollWhile(isPending, ['batch', 'failures']);

    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('import.title'), href: show({ batch: batch.id }) },
    ];

    const retry = () => {
        router.post(ImportRetryController({ batch: batch.id }).url);
    };

    const done = batch.imported + batch.failed;
    // Indeterminate until lines exist, and during a retry: nothing is waiting
    // while the failed rows run again, so a percentage would read as finished.
    const indeterminate = batch.total === 0 || batch.pending === 0;
    const value = indeterminate ? null : (done / batch.total) * 100;
    const progressText =
        batch.total === 0
            ? t('import.waiting')
            : `${done} ${t('import.lines_of')} ${batch.total} ${t('import.lines')}`;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('import.title')} />

            <h1 className="sr-only">{t('import.title')}</h1>

            <SettingsLayout>
                <div className="space-y-6">
                    <Heading
                        variant="small"
                        title={t('import.title')}
                        description={t('import.summary')
                            .replace(':imported', String(batch.imported))
                            .replace(':failed', String(batch.failed))}
                    />

                    {isPending ? (
                        <Progress value={value} data-test="import-progress">
                            <ProgressLabel>
                                {t('import.status_pending')}
                            </ProgressLabel>
                            <span className="ml-auto text-sm text-muted-foreground tabular-nums">
                                {progressText}
                            </span>
                        </Progress>
                    ) : (
                        <p role="status" data-test="import-status">
                            {t(`import.status_${batch.status}`)}
                        </p>
                    )}

                    {failures.length > 0 && (
                        <div className="space-y-4">
                            {batch.failed > FAILURES_SHOWN && (
                                <p className="text-sm text-muted-foreground">
                                    {t('import.failures_capped')}
                                </p>
                            )}

                            <ul className="space-y-2 text-sm">
                                {failures.map((failure) => (
                                    <li key={failure.line_number}>
                                        <span className="font-medium">
                                            {t('import.line')}{' '}
                                            {failure.line_number}
                                        </span>
                                        : {failure.errors.join(' ')}
                                    </li>
                                ))}
                            </ul>

                            {!isPending && (
                                <div className="flex flex-wrap gap-2">
                                    <Button
                                        variant="outline"
                                        nativeButton={false}
                                        data-test="import-error-report"
                                        render={
                                            <a
                                                href={
                                                    ImportErrorReportController(
                                                        { batch: batch.id },
                                                    ).url
                                                }
                                            >
                                                {t('imports.download_errors')}
                                            </a>
                                        }
                                    />
                                    <Button type="button" onClick={retry}>
                                        {t('import.retry')}
                                    </Button>
                                </div>
                            )}
                        </div>
                    )}

                    {!isPending && (
                        <p className="text-sm text-muted-foreground">
                            <Link
                                className="underline underline-offset-4"
                                href={
                                    ImportController.create({
                                        import: batch.import,
                                    }).url
                                }
                            >
                                {t('import.another')}
                            </Link>
                        </p>
                    )}
                </div>
            </SettingsLayout>
        </AppLayout>
    );
}
