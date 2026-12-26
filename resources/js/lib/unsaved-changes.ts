/** The parts of an Inertia visit that decide whether it leaves the page. */
export type VisitShape = {
    method: string;
    prefetch: boolean;
    async: boolean;
    only: string[];
    except: string[];
    url: { pathname: string };
};

/**
 * Whether a visit throws the current page away.
 *
 * A form's own submit is a post or patch, a partial reload names `only` or
 * `except`, and polls and prefetches are background work: none of those are
 * navigation, so none of them may ask.
 */
export function leavesPage(
    visit: VisitShape,
    currentPathname: string,
): boolean {
    return (
        visit.method === 'get' &&
        !visit.prefetch &&
        !visit.async &&
        visit.only.length === 0 &&
        visit.except.length === 0 &&
        visit.url.pathname !== currentPathname
    );
}
