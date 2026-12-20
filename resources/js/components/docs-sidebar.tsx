import { Link } from '@inertiajs/react';
import { useTranslate } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { show } from '@/routes/docs';

export type DocsSection = {
    section: string;
    label: string;
    pages: { slug: string; title: string; description: string }[];
};

/**
 * The docs side nav: every section with its pages, the current page marked.
 */
export function DocsSidebar({
    sections,
    current,
}: {
    sections: DocsSection[];
    current: { section: string; slug: string };
}) {
    const t = useTranslate();

    return (
        <nav
            aria-label={t('site.docs_nav')}
            className="space-y-5 text-sm lg:sticky lg:top-6 lg:max-h-[calc(100vh-3rem)] lg:overflow-y-auto"
        >
            {sections.map((group) => (
                <div key={group.section}>
                    <p className="mb-1 font-mono text-xs tracking-wide text-muted-foreground uppercase">
                        {group.label}
                    </p>
                    <ul className="space-y-0.5">
                        {group.pages.map((page) => {
                            const active =
                                group.section === current.section &&
                                page.slug === current.slug;

                            return (
                                <li key={page.slug}>
                                    <Link
                                        href={show({
                                            section: group.section,
                                            page: page.slug,
                                        })}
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
                                        {page.title}
                                    </Link>
                                </li>
                            );
                        })}
                    </ul>
                </div>
            ))}
        </nav>
    );
}
