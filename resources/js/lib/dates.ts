import type { Locale } from 'react-day-picker';
import { enUS, nl } from 'react-day-picker/locale';

/** The calendar's language for each locale the application ships. */
const calendarLocales: Record<string, Locale> = { en: enUS, nl };

export function calendarLocale(locale: string): Locale {
    return calendarLocales[locale] ?? enUS;
}

function pad(value: number): string {
    return String(value).padStart(2, '0');
}

/**
 * `YYYY-MM-DD` from the local year, month and day. `toISOString()` converts to
 * UTC first, which moves the day for anyone away from Greenwich.
 */
export function toDateString(date: Date): string {
    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
}

/** A local date at midnight, or `null` when the value is not a real day. */
export function parseDateString(value: string | null | undefined): Date | null {
    const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(value ?? '');

    if (match === null) {
        return null;
    }

    const year = Number(match[1]);
    const month = Number(match[2]);
    const day = Number(match[3]);
    const date = new Date(year, month - 1, day);

    if (
        date.getFullYear() !== year ||
        date.getMonth() !== month - 1 ||
        date.getDate() !== day
    ) {
        return null;
    }

    return date;
}

export type DatePreset = {
    key: 'last_7' | 'last_30' | 'this_month';
    from: string;
    /** Null leaves the range open-ended, so it runs up to now. */
    to: string | null;
};

/**
 * The ranges a filter offers in one click, counted back from `today`.
 *
 * They end open rather than at today's date: the server compares the stored
 * UTC date, which is already tomorrow in the evening west of UTC and would
 * hide the newest rows.
 */
export function datePresets(today: Date): DatePreset[] {
    const day = (offset: number) =>
        new Date(
            today.getFullYear(),
            today.getMonth(),
            today.getDate() - offset,
        );

    return [
        { key: 'last_7', from: toDateString(day(6)), to: null },
        {
            key: 'last_30',
            from: toDateString(day(29)),
            to: null,
        },
        {
            key: 'this_month',
            from: toDateString(
                new Date(today.getFullYear(), today.getMonth(), 1),
            ),
            to: null,
        },
    ];
}
