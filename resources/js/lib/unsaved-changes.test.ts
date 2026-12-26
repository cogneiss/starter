import { describe, expect, it } from 'vite-plus/test';
import { leavesPage, type VisitShape } from './unsaved-changes';

const visit = (overrides: Partial<VisitShape> = {}): VisitShape => ({
    method: 'get',
    prefetch: false,
    async: false,
    only: [],
    except: [],
    url: { pathname: '/settings/roles' },
    ...overrides,
});

describe('leavesPage', () => {
    it('is true for a plain get to another path', () => {
        expect(leavesPage(visit(), '/settings/roles/create')).toBe(true);
    });

    it('is false for a post or patch', () => {
        expect(leavesPage(visit({ method: 'post' }), '/x')).toBe(false);
        expect(leavesPage(visit({ method: 'patch' }), '/x')).toBe(false);
    });

    it('is false for a prefetch', () => {
        expect(leavesPage(visit({ prefetch: true }), '/x')).toBe(false);
    });

    it('is false for an async visit', () => {
        expect(leavesPage(visit({ async: true }), '/x')).toBe(false);
    });

    it('is false for a partial reload', () => {
        expect(leavesPage(visit({ only: ['notifications'] }), '/x')).toBe(
            false,
        );
        expect(leavesPage(visit({ except: ['rows'] }), '/x')).toBe(false);
    });

    it('is false for the same path', () => {
        expect(leavesPage(visit(), '/settings/roles')).toBe(false);
    });
});
