import { describe, expect, it } from 'vite-plus/test';
import { formatBytes } from './bytes';

describe('formatBytes', () => {
    it('shows small counts in bytes', () => {
        expect(formatBytes(0)).toBe('0 B');
        expect(formatBytes(1023)).toBe('1023 B');
    });

    it('steps up at 1024', () => {
        expect(formatBytes(1024)).toBe('1 KB');
        expect(formatBytes(1.5 * 1024 * 1024)).toBe('1.5 MB');
    });
});
