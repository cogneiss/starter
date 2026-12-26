/**
 * The version in the preferences key. Column preferences are stored per person
 * per screen, and the shape they are stored in will change. Reading an old
 * shape back into a new table is how a saved preference turns into a blank
 * screen, so the version goes in the key: a shape change orphans the old entry
 * instead of misreading it.
 */
export const PREFERENCES_VERSION = 'v1';

/** What a person has arranged for themselves on one list screen. */
export type Preferences = {
    hidden: string[];
    order: string[];
    widths: Record<string, number>;
};

/**
 * What this person last arranged on this screen, or nothing at all. Anything
 * unreadable is nothing at all: a corrupted entry is not worth a broken table.
 */
export function readPreferences(key: string): Preferences {
    const empty: Preferences = { hidden: [], order: [], widths: {} };

    try {
        const stored = window.localStorage.getItem(key);

        if (stored === null) {
            return empty;
        }

        const parsed: unknown = JSON.parse(stored);

        if (typeof parsed !== 'object' || parsed === null) {
            return empty;
        }

        const hidden: unknown = 'hidden' in parsed ? parsed.hidden : [];
        const order: unknown = 'order' in parsed ? parsed.order : [];
        const widths: unknown = 'widths' in parsed ? parsed.widths : {};

        return {
            hidden: Array.isArray(hidden)
                ? hidden.filter((id): id is string => typeof id === 'string')
                : [],
            order: Array.isArray(order)
                ? order.filter((id): id is string => typeof id === 'string')
                : [],
            widths:
                typeof widths === 'object' && widths !== null
                    ? Object.fromEntries(
                          Object.entries(widths).filter(
                              (entry): entry is [string, number] =>
                                  typeof entry[1] === 'number',
                          ),
                      )
                    : {},
        };
    } catch {
        return empty;
    }
}

/**
 * The columns in the order this person arranged them. Saved ids come first in
 * saved order; an id that no longer names a column is ignored, and a column the
 * saved order has never heard of (one added in a release) follows in declared
 * order instead of vanishing.
 */
export function orderColumns<T extends { id: string }>(
    columns: T[],
    order: string[],
): T[] {
    const known = order.flatMap((id) => {
        const column = columns.find((candidate) => candidate.id === id);

        return column === undefined ? [] : [column];
    });

    return [
        ...new Set(known),
        ...columns.filter((column) => !order.includes(column.id)),
    ];
}
