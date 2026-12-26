import { PublicShell } from '@/components/public-shell';
import { Seo } from '@/components/seo';
import { useTranslate } from '@/lib/i18n';

type Page = {
    title: string;
    description: string;
    version: string;
    html: string;
};

/**
 * The HTML was rendered on the server with raw HTML escaped and unsafe links
 * dropped, which is what makes setting it directly safe.
 */
export default function LegalShow({ page }: { page: Page }) {
    const t = useTranslate();

    return (
        <PublicShell>
            <Seo title={page.title} description={page.description} />
            <article>
                <h1 className="text-3xl font-semibold tracking-tight">
                    {page.title}
                </h1>
                <p className="mt-2 text-sm text-muted-foreground">
                    {t('legal.version')} {page.version}
                </p>
                <div
                    className="prose mt-8 max-w-none dark:prose-invert prose-code:before:content-none prose-code:after:content-none"
                    data-test="legal-body"
                    dangerouslySetInnerHTML={{ __html: page.html }}
                />
            </article>
        </PublicShell>
    );
}
