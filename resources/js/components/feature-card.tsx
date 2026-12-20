import { Link } from '@inertiajs/react';
import { useTranslate } from '@/lib/i18n';
import { show } from '@/routes/features';

type NamedFeature = { name: string; anchor: string };
export type FeatureItem = {
    slug: string;
    title: string;
    summary: string;
    features: NamedFeature[];
};

/**
 * One card for a feature area: a linked title, a one-line summary and a chip
 * for every named feature that jumps to its place on the area page.
 */
export function FeatureCard({ item }: { item: FeatureItem }) {
    const t = useTranslate();

    return (
        <div className="rounded-xl border border-border bg-card p-4 text-card-foreground">
            <Link href={show(item.slug)} className="block hover:underline">
                <h3 className="font-medium">{item.title}</h3>
            </Link>
            <p className="mt-1 text-sm text-muted-foreground">{item.summary}</p>
            {item.features.length > 0 && (
                <ul
                    aria-label={t('site.features_named')}
                    className="mt-3 flex flex-wrap gap-1.5"
                >
                    {item.features.map((feature) => (
                        <li key={feature.anchor}>
                            <Link
                                href={`${show.url(item.slug)}#${feature.anchor}`}
                                className="block rounded-md border border-border bg-muted px-2 py-0.5 text-xs text-foreground hover:bg-accent"
                            >
                                {feature.name}
                            </Link>
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}
