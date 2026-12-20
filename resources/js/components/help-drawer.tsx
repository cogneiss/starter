import { Link, useHttp, usePage } from '@inertiajs/react';
import { CircleHelpIcon } from 'lucide-react';
import { useRef, useState } from 'react';
import { DocProse } from '@/components/doc-prose';
import { Button } from '@/components/ui/button';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { Skeleton } from '@/components/ui/skeleton';
import { useTranslate } from '@/lib/i18n';
import { transitionStyle } from '@/lib/motion';
import { show as docsShow } from '@/routes/docs';
import { show as helpShow } from '@/routes/help';
import type { RenderedDocPage } from '@/types/generated';

type State =
    | { status: 'idle' }
    | { status: 'loading' }
    | { status: 'failed' }
    | { status: 'ready'; key: string; page: RenderedDocPage };

/**
 * The public docs page that explains this screen, read in a drawer.
 *
 * The server decides which page that is (`helpTopic`); with none, there is no
 * button. The page is fetched on first open and again only when the screen
 * has moved on to another topic.
 */
export function HelpDrawer() {
    const t = useTranslate();
    const topic = usePage().props.helpTopic;
    const [open, setOpen] = useState(false);
    const [state, setState] = useState<State>({ status: 'idle' });
    const latest = useRef('');
    const { submit } = useHttp<Record<string, never>, RenderedDocPage>({});

    if (topic === null) {
        return null;
    }

    const { section, page: slug } = topic;
    const key = `${section}/${slug}`;

    function load() {
        if (state.status === 'ready' && state.key === key) {
            return;
        }

        latest.current = key;
        setState({ status: 'loading' });

        submit(helpShow({ section, page: slug }))
            .then((page) => {
                if (latest.current === key) {
                    setState({ status: 'ready', key, page });
                }
            })
            .catch(() => {
                if (latest.current === key) {
                    setState({ status: 'failed' });
                }
            });
    }

    function onOpenChange(next: boolean) {
        setOpen(next);

        if (next) {
            load();
        }
    }

    return (
        <>
            <Button
                variant="ghost"
                size="icon"
                aria-label={t('help.open')}
                data-test="help-trigger"
                onClick={() => onOpenChange(true)}
            >
                <CircleHelpIcon />
            </Button>
            <Sheet open={open} onOpenChange={onOpenChange}>
                <SheetContent
                    data-test="help-drawer"
                    className="overflow-y-auto sm:max-w-xl"
                    style={transitionStyle('drawer')}
                >
                    <SheetHeader>
                        <SheetTitle>
                            {state.status === 'ready'
                                ? state.page.title
                                : t('help.title')}
                        </SheetTitle>
                        <SheetDescription>
                            {t('help.description')}
                        </SheetDescription>
                    </SheetHeader>
                    <div className="px-4 pb-4">
                        {state.status === 'ready' && (
                            <>
                                <DocProse html={state.page.html} />
                                <Link
                                    href={docsShow({
                                        section: state.page.section,
                                        page: state.page.slug,
                                    })}
                                    className="mt-6 inline-block text-sm text-muted-foreground hover:underline"
                                >
                                    {t('help.full_page')}
                                </Link>
                            </>
                        )}
                        {state.status === 'failed' && (
                            <p role="alert" className="text-sm">
                                {t('help.failed')}
                            </p>
                        )}
                        {(state.status === 'loading' ||
                            state.status === 'idle') && (
                            <div
                                className="grid gap-3"
                                role="status"
                                aria-label={t('help.loading')}
                            >
                                <Skeleton className="h-6 w-2/3" />
                                <Skeleton className="h-4 w-full" />
                                <Skeleton className="h-4 w-full" />
                                <Skeleton className="h-4 w-5/6" />
                            </div>
                        )}
                    </div>
                </SheetContent>
            </Sheet>
        </>
    );
}
