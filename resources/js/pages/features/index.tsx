import { FeatureCard } from '@/components/feature-card';
import type { FeatureItem } from '@/components/feature-card';
import { PublicShell } from '@/components/public-shell';
import { Seo } from '@/components/seo';
import { useTranslate } from '@/lib/i18n';

type Group = { title: string; items: FeatureItem[] };

export default function FeaturesIndex({ groups }: { groups: Group[] }) {
    const t = useTranslate();

    return (
        <PublicShell width="wide">
            <Seo
                title={t('site.features_title')}
                description={t('site.features_description')}
            />
            <h1 className="text-3xl font-semibold tracking-tight">
                {t('site.features_title')}
            </h1>
            <p className="mt-2 text-muted-foreground">
                {t('site.features_description')}
            </p>
            {groups.map((group) => (
                <section key={group.title} className="mt-10">
                    <h2 className="font-mono text-sm text-muted-foreground">
                        {group.title}
                    </h2>
                    <div className="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                        {group.items.map((item) => (
                            <FeatureCard key={item.slug} item={item} />
                        ))}
                    </div>
                </section>
            ))}
        </PublicShell>
    );
}
