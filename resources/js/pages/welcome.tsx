import { Link } from '@inertiajs/react';
import { FeatureCard } from '@/components/feature-card';
import type { FeatureItem } from '@/components/feature-card';
import { PublicShell, repositoryUrl } from '@/components/public-shell';
import { Seo } from '@/components/seo';
import { buttonVariants } from '@/components/ui/button';
import { useTranslate } from '@/lib/i18n';
import { index as docsIndex, show as docsShow } from '@/routes/docs';
import { index as featuresIndex } from '@/routes/features';

type FeatureGroup = { title: string; items: FeatureItem[] };

type DocSection = {
    section: string;
    label: string;
    pages: { slug: string; title: string }[];
};

const values = ['tenancy', 'auth', 'types', 'agents'] as const;

const commands = [
    'laravel new example-app --using=cogneiss/starter',
    'cd example-app && composer setup',
    'php artisan app:make-resource Project',
];

export default function Welcome({
    featureGroups = [],
    docSections = [],
}: {
    canRegister?: boolean;
    featureGroups?: FeatureGroup[];
    docSections?: DocSection[];
}) {
    const t = useTranslate();
    const setup = docsShow({ section: 'getting-started', page: 'setup' });

    return (
        <PublicShell width="wide">
            <Seo
                title={t('site.welcome_title')}
                description={t('site.welcome_description')}
            />

            <section className="grid gap-10 py-8 lg:grid-cols-2 lg:items-center">
                <div>
                    <p className="font-mono text-sm text-muted-foreground">
                        {t('site.hero_eyebrow')}
                    </p>
                    <h1 className="mt-4 text-4xl font-semibold tracking-tight text-balance sm:text-5xl">
                        {t('site.hero_title')}
                    </h1>
                    <p className="mt-5 max-w-xl text-muted-foreground">
                        {t('site.hero_body')}
                    </p>
                    <div className="mt-8 flex flex-wrap gap-3">
                        <Link
                            href={setup}
                            className={buttonVariants({ size: 'lg' })}
                        >
                            {t('site.cta_docs')}
                        </Link>
                        <Link
                            href={featuresIndex()}
                            className={buttonVariants({
                                size: 'lg',
                                variant: 'outline',
                            })}
                        >
                            {t('site.cta_features')}
                        </Link>
                        <a
                            href={repositoryUrl}
                            className={buttonVariants({
                                size: 'lg',
                                variant: 'ghost',
                            })}
                        >
                            {t('site.cta_github')}
                        </a>
                    </div>
                </div>
                <pre
                    aria-label="Terminal"
                    className="rounded-xl border border-border bg-muted p-5 font-mono text-sm leading-relaxed break-words whitespace-pre-wrap text-foreground"
                >
                    {commands.map((command) => (
                        <code key={command} className="block">
                            <span className="select-none">$ </span>
                            {command}
                        </code>
                    ))}
                    <code className="mt-3 block text-foreground italic">
                        {t('site.terminal_note')}
                    </code>
                </pre>
            </section>

            <section className="mt-16 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                {values.map((value) => (
                    <div
                        key={value}
                        className="rounded-xl border border-border bg-card p-5 text-card-foreground"
                    >
                        <h2 className="font-medium">
                            {t(`site.value_${value}_title`)}
                        </h2>
                        <p className="mt-2 text-sm text-muted-foreground">
                            {t(`site.value_${value}_body`)}
                        </p>
                    </div>
                ))}
            </section>

            <section className="mt-20">
                <h2 className="text-2xl font-semibold tracking-tight">
                    {t('site.all_features_title')}
                </h2>
                <p className="mt-2 text-muted-foreground">
                    {t('site.all_features_body')}
                </p>
                {featureGroups.map((group) => (
                    <div key={group.title} className="mt-8">
                        <h3 className="font-mono text-sm text-muted-foreground">
                            {group.title}
                        </h3>
                        <div className="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                            {group.items.map((item) => (
                                <FeatureCard key={item.slug} item={item} />
                            ))}
                        </div>
                    </div>
                ))}
            </section>

            <section className="mt-20 rounded-xl border border-border bg-card p-8 text-card-foreground">
                <h2 className="text-2xl font-semibold tracking-tight">
                    {t('site.docs_band_title')}
                </h2>
                <p className="mt-2 max-w-2xl text-muted-foreground">
                    {t('site.docs_band_body')}
                </p>
                <div className="mt-6 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                    {docSections.map((section) => (
                        <div key={section.section}>
                            <h3 className="font-mono text-sm text-muted-foreground">
                                {section.label}
                            </h3>
                            <ul className="mt-2 space-y-1 text-sm">
                                {section.pages.map((page) => (
                                    <li key={page.slug}>
                                        <Link
                                            href={docsShow({
                                                section: section.section,
                                                page: page.slug,
                                            })}
                                            className="hover:underline"
                                        >
                                            {page.title}
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        </div>
                    ))}
                </div>
                <Link
                    href={docsIndex()}
                    className={buttonVariants({
                        size: 'lg',
                        variant: 'outline',
                        className: 'mt-8',
                    })}
                >
                    {t('site.cta_docs_all')}
                </Link>
            </section>

            <section className="mt-20 text-center">
                <h2 className="text-3xl font-semibold tracking-tight text-balance">
                    {t('site.closing_title')}
                </h2>
                <p className="mt-3 text-muted-foreground">
                    {t('site.closing_body')}
                </p>
                <div className="mt-6 flex flex-wrap justify-center gap-3">
                    <Link
                        href={setup}
                        className={buttonVariants({ size: 'lg' })}
                    >
                        {t('site.cta_docs')}
                    </Link>
                    <a
                        href={repositoryUrl}
                        className={buttonVariants({
                            size: 'lg',
                            variant: 'outline',
                        })}
                    >
                        {t('site.cta_github')}
                    </a>
                </div>
            </section>
        </PublicShell>
    );
}
