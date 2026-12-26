import { usePage } from '@inertiajs/react';
import { CalendarDays } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Calendar } from '@/components/ui/calendar';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import { calendarLocale, parseDateString, toDateString } from '@/lib/dates';
import { useTranslate } from '@/lib/i18n';

type Props = {
    id?: string;
    name?: string;
    /** `YYYY-MM-DD`, or an empty string for no date. */
    value: string;
    onChange: (value: string) => void;
    /** Called when the popover closes, so live validation still runs. */
    onBlur?: () => void;
    /** The earliest day that can be chosen, `YYYY-MM-DD`. */
    min?: string;
    placeholder?: string;
};

/** One date in a popover calendar; choosing a day closes it. */
export function DatePicker({
    id,
    name,
    value,
    onChange,
    onBlur,
    min,
    placeholder,
}: Props) {
    const t = useTranslate();
    const { locale } = usePage().props;
    const [open, setOpen] = useState(false);

    const selected = parseDateString(value) ?? undefined;
    const earliest = parseDateString(min) ?? undefined;

    const close = () => {
        setOpen(false);
        onBlur?.();
    };

    return (
        <Popover
            open={open}
            onOpenChange={(next) => {
                setOpen(next);

                if (!next) {
                    onBlur?.();
                }
            }}
        >
            <PopoverTrigger
                render={
                    <Button
                        id={id}
                        type="button"
                        variant="outline"
                        className="mt-1 w-full justify-start font-normal"
                        data-test={name ? `${name}-trigger` : undefined}
                    >
                        <CalendarDays />
                        {selected
                            ? new Intl.DateTimeFormat(locale, {
                                  dateStyle: 'medium',
                              }).format(selected)
                            : (placeholder ?? t('date_picker.choose'))}
                    </Button>
                }
            />

            {name && <input type="hidden" name={name} value={value} />}

            <PopoverContent
                align="start"
                className="w-auto gap-2"
                aria-label={placeholder ?? t('date_picker.choose')}
            >
                <Calendar
                    mode="single"
                    locale={calendarLocale(locale)}
                    selected={selected}
                    defaultMonth={selected ?? earliest}
                    disabled={earliest ? { before: earliest } : undefined}
                    onSelect={(date) => {
                        onChange(date ? toDateString(date) : '');
                        close();
                    }}
                />

                {value !== '' && (
                    <Button
                        type="button"
                        size="sm"
                        variant="ghost"
                        data-test={name ? `${name}-clear` : undefined}
                        onClick={() => {
                            onChange('');
                            close();
                        }}
                    >
                        {t('date_picker.clear')}
                    </Button>
                )}
            </PopoverContent>
        </Popover>
    );
}
