import { describe, expect, it } from 'vite-plus/test';
import { orderColumns } from './data-table-preferences';

const columns = [{ id: 'a' }, { id: 'b' }, { id: 'c' }];

describe('orderColumns', () => {
    it('keeps the declared order when nothing is saved', () => {
        expect(orderColumns(columns, [])).toEqual(columns);
    });

    it('follows a full saved order', () => {
        expect(orderColumns(columns, ['c', 'a', 'b'])).toEqual([
            { id: 'c' },
            { id: 'a' },
            { id: 'b' },
        ]);
    });

    it('ignores a saved id that is no longer a column', () => {
        expect(orderColumns(columns, ['gone', 'b', 'a', 'c'])).toEqual([
            { id: 'b' },
            { id: 'a' },
            { id: 'c' },
        ]);
    });

    it('keeps a column added after the order was saved', () => {
        expect(orderColumns(columns, ['b', 'a'])).toEqual([
            { id: 'b' },
            { id: 'a' },
            { id: 'c' },
        ]);
    });
});
