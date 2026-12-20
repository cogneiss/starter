import { Link } from '@inertiajs/react';
import type { FeatureItem } from '@/components/feature-card';
import { PublicShell } from '@/components/public-shell';
import { Seo } from '@/components/seo';
import { useTranslate } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { index as docsIndex } from '@/routes/docs';
import { show } from '@/routes/features';

type Neighbour = { slug: string; title: string } | null;

type Props = {
    section: { slug: string; title: string; group: string; html: string };
    groups: { title: string; items: FeatureItem[] }[];
    previous: Neighbour;
    next: Neighbour;
};

/**
 * The HTML was rendered on the server with raw HTML escaped and unsafe links
 * dropped, which is what makes setting it directly safe.
 */
export default function FeaturesShow({
    section,
    groups,
    previous,
    next,
}: Props) {
    const t = useTranslate();

    return (
        <PublicShell width="wide">
            <Seo
                title={section.title}
                description={t('site.features_description')}
            />
            <div className="grid gap-10 lg:grid-cols-[16rem_minmax(0,1fr)]">
                <nav
                    aria-label={t('site.features')}
                    className="space-y-5 text-sm lg:sticky lg:top-6 lg:max-h-[calc(100vh-3rem)] lg:self-start lg:overflow-y-auto"
                >
                    {groups.map((group) => (
                        <div key={group.title}>
                            <p className="mb-1 font-mono text-xs tracking-wide text-muted-foreground uppercase">
                                {group.title}
                            </p>
                            <ul className="space-y-0.5">
                                {group.items.map((item) => {
                                    const active = item.slug === section.slug;

                                    return (
                                        <li key={item.slug}>
                                            <Link
                                                href={show(item.slug)}
                                                aria-current={
                                                    active ? 'page' : undefined
                                                }
                                                className={cn(
                                                    'block rounded-md px-2 py-1 hover:bg-muted',
                                                    active
                                                        ? 'bg-muted font-medium text-foreground'
                                                        : 'text-muted-foreground',
                                                )}
                                            >
                                                {item.title}
                                            </Link>
                                        </li>
                                    );
                                })}
                            </ul>
                        </div>
                    ))}
                </nav>
                <article className="min-w-0">
                    <p className="font-mono text-sm text-muted-foreground">
                        {section.group}
                    </p>
                    <h1 className="mt-1 text-3xl font-semibold tracking-tight">
                        {section.title}
                    </h1>
                    <div
                        className="prose mt-8 max-w-none dark:prose-invert prose-code:before:content-none prose-code:after:content-none"
                        dangerouslySetInnerHTML={{ __html: section.html }}
                    />
                    <div className="mt-10 flex flex-wrap items-center justify-between gap-4 border-t border-border pt-6 text-sm">
                        {previous ? (
                            <Link
                                href={show(previous.slug)}
                                className="hover:underline"
                            >
                                <span className="block text-muted-foreground">
                                    {t('site.features_previous')}
                                </span>
                                {previous.title}
                            </Link>
                        ) : (
                            <span />
                        )}
                        <Link href={docsIndex()} className="hover:underline">
                            {t('site.docs_nav')}
                        </Link>
                        {next ? (
                            <Link
                                href={show(next.slug)}
                                className="text-right hover:underline"
                            >
                                <span className="block text-muted-foreground">
                                    {t('site.features_next')}
                                </span>
                                {next.title}
                            </Link>
                        ) : (
                            <span />
                        )}
                    </div>
                </article>
            </div>
        </PublicShell>
    );
}
