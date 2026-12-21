import { useTranslate } from '@/lib/i18n';

export default function PlanUpgradeNotice({
    feature,
}: {
    feature:
        | 'custom_roles'
        | 'custom_domains'
        | 'domain_join'
        | 'media_library';
}) {
    const t = useTranslate();

    return (
        <div
            role="note"
            className="space-y-1 rounded-lg border bg-muted/50 p-3 text-sm"
            data-test="plan-upgrade-notice"
        >
            <p className="font-medium">
                {t(`plan_gate.features.${feature}`)}: {t('plan_gate.title')}
            </p>
            <p className="text-muted-foreground">{t('plan_gate.body')}</p>
        </div>
    );
}
