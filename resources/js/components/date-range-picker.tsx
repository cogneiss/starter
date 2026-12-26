import { usePage } from '@inertiajs/react';
import { CalendarDays } from 'lucide-react';
import { useState } from 'react';
import type { DateRange } from 'react-day-picker';
import { Button } from '@/components/ui/button';
import { Calendar } from '@/components/ui/calendar';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import {
    calendarLocale,
    datePresets,
    parseDateString,
    toDateString,
} from '@/lib/dates';
import { useTranslate } from '@/lib/i18n';

export type DateBounds = { from: string | null; to: string | null };

type Props = DateBounds & {
    label: string;
    name: string;
    onChange: (bounds: DateBounds) => void;
};

/**
 * A date range in one popover: two typeable inputs, a calendar and a few
 * presets. The typed inputs stay because range mode always starts with a start
 * date; they are the only way to say "until X, with no start".
 */
export function DateRangePicker({ label, name, from, to, onChange }: Props) {
    const t = useTranslate();
    const { locale } = usePage().props;
    const [open, setOpen] = useState(false);
    const [today] = useState(() => new Date());
    const [draft, setDraft] = useState<DateBounds>({ from, to });

    const format = (value: string | null) => {
        const date = parseDateString(value);

        return date === null
            ? ''
            : new Intl.DateTimeFormat(locale, { dateStyle: 'medium' }).format(
                  date,
              );
    };

    const summary =
        from && to
            ? `${format(from)} - ${format(to)}`
            : from
              ? `${t('date_picker.from')} ${format(from)}`
              : to
                ? `${t('date_picker.until')} ${format(to)}`
                : t('date_picker.any');

    function apply(next: DateBounds) {
        setDraft(next);
        onChange(next);
    }

    const selected: DateRange | undefined =
        draft.from || draft.to
            ? {
                  from: parseDateString(draft.from) ?? undefined,
                  to: parseDateString(draft.to) ?? undefined,
              }
            : undefined;

    return (
        <Popover
            open={open}
            onOpenChange={(next) => {
                if (next) {
                    setDraft({ from, to });
                }

                setOpen(next);
            }}
        >
            <PopoverTrigger
                render={
                    <Button
                        variant="outline"
                        size="sm"
                        className="min-w-40 justify-start"
                        data-test={`${name}-trigger`}
                        aria-label={`${label}: ${summary}`}
                    >
                        <CalendarDays />
                        {summary}
                    </Button>
                }
            />

            <PopoverContent
                align="start"
                className="w-auto gap-3"
                aria-label={label}
            >
                <div className="flex gap-2">
                    {(['from', 'to'] as const).map((bound) => (
                        <div key={bound} className="grid flex-1 gap-1">
                            <Label
                                htmlFor={`${name}-${bound}`}
                                className="text-xs"
                            >
                                {t(`date_picker.${bound}`)}
                            </Label>
                            <Input
                                id={`${name}-${bound}`}
                                type="date"
                                data-test={`${name}-${bound}`}
                                value={draft[bound] ?? ''}
                                onChange={(event) =>
                                    apply({
                                        ...draft,
                                        [bound]: event.target.value || null,
                                    })
                                }
                            />
                        </div>
                    ))}
                </div>

                <Calendar
                    mode="range"
                    numberOfMonths={1}
                    locale={calendarLocale(locale)}
                    selected={selected}
                    defaultMonth={
                        parseDateString(draft.from ?? draft.to) ?? undefined
                    }
                    onSelect={(range) =>
                        apply({
                            from: range?.from ? toDateString(range.from) : null,
                            to: range?.to ? toDateString(range.to) : null,
                        })
                    }
                />

                <div className="flex flex-wrap gap-1.5">
                    {datePresets(today).map((preset) => (
                        <Button
                            key={preset.key}
                            type="button"
                            size="xs"
                            variant="outline"
                            data-test={`${name}-preset-${preset.key}`}
                            onClick={() =>
                                apply({ from: preset.from, to: preset.to })
                            }
                        >
                            {t(`date_picker.${preset.key}`)}
                        </Button>
                    ))}
                </div>

                {(draft.from || draft.to) && (
                    <Button
                        type="button"
                        size="sm"
                        variant="ghost"
                        data-test={`${name}-clear`}
                        onClick={() => apply({ from: null, to: null })}
                    >
                        {t('date_picker.clear')}
                    </Button>
                )}
            </PopoverContent>
        </Popover>
    );
}
