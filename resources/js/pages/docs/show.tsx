import { Link } from '@inertiajs/react';
import { DocsSidebar } from '@/components/docs-sidebar';
import type { DocsSection } from '@/components/docs-sidebar';
import { PublicShell } from '@/components/public-shell';
import { Seo } from '@/components/seo';
import {
    Breadcrumb,
    BreadcrumbItem,
    BreadcrumbLink,
    BreadcrumbList,
    BreadcrumbPage,
    BreadcrumbSeparator,
} from '@/components/ui/breadcrumb';
import { useTranslate } from '@/lib/i18n';
import { index } from '@/routes/docs';

type Props = {
    page: {
        section: string;
        slug: string;
        title: string;
        description: string;
        html: string;
        sourceUrl: string;
    };
    sections: DocsSection[];
};

/**
 * The HTML was rendered on the server with raw HTML escaped and unsafe links
 * dropped, which is what makes setting it directly safe.
 */
export default function DocsShow({ page, sections }: Props) {
    const t = useTranslate();
    const label =
        sections.find((section) => section.section === page.section)?.label ??
        page.section;

    return (
        <PublicShell width="wide">
            <Seo title={page.title} description={page.description} />
            <div className="grid gap-10 lg:grid-cols-[16rem_minmax(0,1fr)]">
                <DocsSidebar sections={sections} current={page} />
                <article className="min-w-0">
                    <Breadcrumb>
                        <BreadcrumbList>
                            <BreadcrumbItem>
                                <BreadcrumbLink
                                    render={<Link href={index()} />}
                                >
                                    {t('site.docs_title')}
                                </BreadcrumbLink>
                            </BreadcrumbItem>
                            <BreadcrumbSeparator />
                            <BreadcrumbItem>
                                <BreadcrumbPage>{label}</BreadcrumbPage>
                            </BreadcrumbItem>
                        </BreadcrumbList>
                    </Breadcrumb>
                    <h1 className="mt-4 text-3xl font-semibold tracking-tight">
                        {page.title}
                    </h1>
                    <div
                        className="prose mt-8 max-w-none dark:prose-invert prose-code:before:content-none prose-code:after:content-none"
                        dangerouslySetInnerHTML={{ __html: page.html }}
                    />
                    <a
                        href={page.sourceUrl}
                        className="mt-10 inline-block text-sm text-muted-foreground hover:underline"
                    >
                        {t('site.docs_source')}
                    </a>
                </article>
            </div>
        </PublicShell>
    );
}
