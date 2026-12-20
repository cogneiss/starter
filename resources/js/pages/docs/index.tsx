import { Link } from '@inertiajs/react';
import type { DocsSection } from '@/components/docs-sidebar';
import { PublicShell } from '@/components/public-shell';
import { Seo } from '@/components/seo';
import { useTranslate } from '@/lib/i18n';
import { show } from '@/routes/docs';

export default function DocsIndex({ sections }: { sections: DocsSection[] }) {
    const t = useTranslate();

    return (
        <PublicShell width="wide">
            <Seo
                title={t('site.docs_title')}
                description={t('site.docs_description')}
            />
            <h1 className="text-3xl font-semibold tracking-tight">
                {t('site.docs_title')}
            </h1>
            <p className="mt-2 text-muted-foreground">
                {t('site.docs_description')}
            </p>
            <div className="mt-10 grid gap-6 lg:grid-cols-2">
                {sections.map((section) => (
                    <section
                        key={section.section}
                        className="rounded-xl border border-border bg-card p-5 text-card-foreground"
                    >
                        <h2 className="font-mono text-sm text-muted-foreground">
                            {section.label}
                        </h2>
                        <ul className="mt-3 space-y-3">
                            {section.pages.map((page) => (
                                <li key={page.slug}>
                                    <Link
                                        href={show({
                                            section: section.section,
                                            page: page.slug,
                                        })}
                                        className="font-medium hover:underline"
                                    >
                                        {page.title}
                                    </Link>
                                    <p className="text-sm text-muted-foreground">
                                        {page.description}
                                    </p>
                                </li>
                            ))}
                        </ul>
                    </section>
                ))}
            </div>
        </PublicShell>
    );
}
