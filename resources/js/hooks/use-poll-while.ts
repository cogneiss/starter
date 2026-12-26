import { usePoll } from '@inertiajs/react';
import { useEffect } from 'react';

const POLL_INTERVAL_MS = 2500;

/**
 * Reloads the named props every few seconds while `active` is true.
 *
 * Polling, not broadcasting: it works without a realtime key, and Inertia
 * slows the poll by itself in a hidden tab.
 */
export function usePollWhile(active: boolean, only: string[]): void {
    const { start, stop } = usePoll(
        POLL_INTERVAL_MS,
        { only },
        { autoStart: false },
    );

    useEffect(() => {
        if (active) {
            start();
        } else {
            stop();
        }

        return stop;
    }, [active, start, stop]);
}
