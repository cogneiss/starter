import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTranslate } from '@/lib/i18n';

const HEX = /^#[0-9a-fA-F]{6}$/;

export default function BrandColourField({
    id,
    label,
    value,
    fallback,
    onChange,
    onBlur,
    error,
}: {
    id: string;
    label: string;
    value: string | null;
    fallback: string;
    onChange: (value: string | null) => void;
    onBlur?: () => void;
    error?: string;
}) {
    const t = useTranslate();

    return (
        <div className="grid gap-2">
            <Label htmlFor={id}>{label}</Label>

            <div className="flex flex-wrap items-center gap-3">
                <input
                    type="color"
                    id={id}
                    name={id}
                    aria-label={label}
                    className="h-9 w-12 cursor-pointer rounded-md border border-input bg-transparent p-1"
                    value={(value !== null && HEX.test(value)
                        ? value
                        : fallback
                    ).toLowerCase()}
                    onChange={(event) => onChange(event.target.value)}
                    onBlur={onBlur}
                    data-test={`${id}-picker`}
                />

                <Input
                    className="w-32 font-mono"
                    aria-label={`${label}: ${t('brand.hex')}`}
                    value={value ?? ''}
                    placeholder={fallback}
                    maxLength={7}
                    onChange={(event) => {
                        const next = event.target.value.trim();

                        onChange(next === '' ? null : next);
                    }}
                    onBlur={onBlur}
                    data-test={`${id}-hex`}
                />

                {value === null ? (
                    <span className="text-sm text-muted-foreground">
                        {t('brand.default')}
                    </span>
                ) : (
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() => {
                            onChange(null);
                            onBlur?.();
                        }}
                        data-test={`${id}-reset`}
                    >
                        {t('brand.use_default')}
                    </Button>
                )}
            </div>

            <InputError message={error} />
        </div>
    );
}
