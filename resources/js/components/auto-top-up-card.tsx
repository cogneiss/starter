import { Form } from '@inertiajs/react';
import { useState } from 'react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import { useTranslate } from '@/lib/i18n';
import { autoTopUp as autoTopUpRoute } from '@/routes/organization-billing';
import type { BillingAutoTopUp, BillingCreditPack } from '@/types';

const usd = (micros: number) =>
    new Intl.NumberFormat(undefined, {
        style: 'currency',
        currency: 'USD',
        maximumFractionDigits: 0,
    }).format(micros / 1_000_000);

/**
 * The owner's automatic top-up choice: on or off, the pack, the balance that
 * triggers a purchase, a cap per month and the consent to the charge. Turning
 * it on always asks for the consent again.
 */
export default function AutoTopUpCard({
    autoTopUp,
    packs,
}: {
    autoTopUp: BillingAutoTopUp;
    packs: BillingCreditPack[];
}) {
    const t = useTranslate();
    const [enabled, setEnabled] = useState(autoTopUp.enabled);
    const [consent, setConsent] = useState(false);
    const [pack, setPack] = useState(autoTopUp.pack);
    const [threshold, setThreshold] = useState(
        String(autoTopUp.thresholdMicros),
    );
    const [limit, setLimit] = useState(String(autoTopUp.monthlyLimit));

    const limits = Array.from({ length: autoTopUp.maxPerMonth }, (_, index) =>
        String(index + 1),
    );

    return (
        <Form
            {...autoTopUpRoute.form.put()}
            disableWhileProcessing
            className="space-y-4"
            data-test="auto-top-up-card"
        >
            {({ processing, errors }) => (
                <>
                    <Heading
                        variant="small"
                        title={t('billing.credits.auto.title')}
                        description={t('billing.credits.auto.description')}
                    />

                    {/* One copy line per App\Enums\AiAutoTopUpStop case, in lang/<locale>/ui.php. */}
                    {autoTopUp.stoppedReason !== null && (
                        <Alert data-test="auto-top-up-stopped">
                            <AlertDescription>
                                {t(
                                    `billing.credits.auto.stopped.${autoTopUp.stoppedReason}`,
                                )}
                            </AlertDescription>
                        </Alert>
                    )}

                    <input
                        type="hidden"
                        name="enabled"
                        value={enabled ? '1' : '0'}
                    />

                    <div className="flex items-center gap-2">
                        <Checkbox
                            id="auto-top-up-enabled"
                            checked={enabled}
                            onCheckedChange={(next) => {
                                setEnabled(next);
                                setConsent(false);
                            }}
                            data-test="auto-top-up-enabled"
                        />
                        <Label htmlFor="auto-top-up-enabled">
                            {t('billing.credits.auto.enabled')}
                        </Label>
                    </div>

                    {enabled && (
                        <div className="space-y-4">
                            <div className="grid gap-2">
                                <Label>{t('billing.credits.auto.pack')}</Label>
                                <input type="hidden" name="pack" value={pack} />
                                <Select
                                    value={pack}
                                    onValueChange={(next) =>
                                        next !== null && setPack(next)
                                    }
                                >
                                    <SelectTrigger
                                        className="w-full max-w-xs"
                                        data-test="auto-top-up-pack"
                                    >
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {packs.map((option) => (
                                            <SelectItem
                                                key={option.key}
                                                value={option.key}
                                            >
                                                {option.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError message={errors.pack} />
                            </div>

                            <div className="grid gap-2">
                                <Label>
                                    {t('billing.credits.auto.threshold')}
                                </Label>
                                <input
                                    type="hidden"
                                    name="threshold_micros"
                                    value={threshold}
                                />
                                <Select
                                    value={threshold}
                                    onValueChange={(next) =>
                                        next !== null && setThreshold(next)
                                    }
                                >
                                    <SelectTrigger
                                        className="w-full max-w-xs"
                                        data-test="auto-top-up-threshold"
                                    >
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {autoTopUp.thresholds.map((micros) => (
                                            <SelectItem
                                                key={micros}
                                                value={String(micros)}
                                            >
                                                {usd(micros)}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError message={errors.threshold_micros} />
                            </div>

                            <div className="grid gap-2">
                                <Label>{t('billing.credits.auto.limit')}</Label>
                                <input
                                    type="hidden"
                                    name="monthly_limit"
                                    value={limit}
                                />
                                <Select
                                    value={limit}
                                    onValueChange={(next) =>
                                        next !== null && setLimit(next)
                                    }
                                >
                                    <SelectTrigger
                                        className="w-full max-w-xs"
                                        data-test="auto-top-up-limit"
                                    >
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {limits.map((count) => (
                                            <SelectItem
                                                key={count}
                                                value={count}
                                            >
                                                {count}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError message={errors.monthly_limit} />
                            </div>

                            <div className="grid gap-2">
                                {consent && (
                                    <input
                                        type="hidden"
                                        name="consent"
                                        value="1"
                                    />
                                )}
                                <div className="flex items-start gap-2">
                                    <Checkbox
                                        id="auto-top-up-consent"
                                        checked={consent}
                                        onCheckedChange={setConsent}
                                        data-test="auto-top-up-consent"
                                    />
                                    <Label
                                        htmlFor="auto-top-up-consent"
                                        className="leading-snug"
                                    >
                                        {t('billing.credits.auto.consent')}
                                    </Label>
                                </div>
                                <InputError message={errors.consent} />
                            </div>
                        </div>
                    )}

                    <InputError message={errors.enabled} />

                    <div className="space-y-2">
                        <Button type="submit" data-test="auto-top-up-save">
                            {processing && <Spinner />}
                            {t('billing.credits.auto.save')}
                        </Button>
                        <p className="text-sm text-muted-foreground">
                            {t('billing.credits.auto.used')
                                .replace(
                                    ':used',
                                    String(autoTopUp.usedThisMonth),
                                )
                                .replace(
                                    ':limit',
                                    String(autoTopUp.monthlyLimit),
                                )}
                        </p>
                    </div>
                </>
            )}
        </Form>
    );
}
