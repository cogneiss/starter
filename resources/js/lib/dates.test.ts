import { describe, expect, it } from 'vite-plus/test';
import {
    calendarLocale,
    datePresets,
    parseDateString,
    toDateString,
} from './dates';

describe('dates', () => {
    it('round trips a day', () => {
        expect(toDateString(parseDateString('2026-02-28')!)).toBe('2026-02-28');
    });

    it('keeps the local day at 23:30', () => {
        expect(toDateString(new Date(2026, 11, 31, 23, 30))).toBe('2026-12-31');
    });

    it('gives null for malformed input', () => {
        for (const value of [
            '',
            null,
            undefined,
            '2026-2-3',
            '2026-02-30',
            'x',
        ]) {
            expect(parseDateString(value)).toBeNull();
        }
    });

    it('counts presets back across a month boundary', () => {
        const presets = datePresets(new Date(2026, 2, 3));

        expect(presets.map((preset) => [preset.from, preset.to])).toEqual([
            ['2026-02-25', null],
            ['2026-02-02', null],
            ['2026-03-01', null],
        ]);
    });

    it('leaves the end open so evening rows west of UTC stay in range', () => {
        for (const preset of datePresets(new Date(2026, 2, 3, 21, 30))) {
            expect(preset.to).toBeNull();
        }
    });

    it('counts presets back across a year boundary', () => {
        const presets = datePresets(new Date(2026, 0, 2));

        expect(presets.map((preset) => preset.from)).toEqual([
            '2025-12-27',
            '2025-12-04',
            '2026-01-01',
        ]);
    });

    it('falls back to English for an unknown locale', () => {
        expect(calendarLocale('xx').code).toBe('en-US');
        expect(calendarLocale('nl').code).toBe('nl');
    });
});
