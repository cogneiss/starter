import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import {
    motionTransitions,
    sortableTransition,
    transitionStyle,
} from './motion';

describe('transitionStyle', () => {
    it('emits the named transition as an inline style', () => {
        expect(transitionStyle('rise')).toEqual({
            transitionProperty: 'opacity, transform',
            transitionDuration: '200ms',
            transitionTimingFunction: motionTransitions.rise.easing,
        });
    });

    it('animates only composited properties', () => {
        for (const name of ['fade', 'rise', 'drawer', 'pop'] as const) {
            expect(transitionStyle(name).transitionProperty).toMatch(
                /^(opacity|transform)(, (opacity|transform))?$/,
            );
        }
    });
});

describe('sortableTransition', () => {
    afterEach(() => {
        vi.unstubAllGlobals();
    });

    it('uses the rise transition for a drag', () => {
        expect(sortableTransition()).toEqual({
            duration: motionTransitions.rise.duration,
            easing: motionTransitions.rise.easing,
        });
    });

    it('is null under reduced motion', () => {
        vi.stubGlobal('matchMedia', () => ({ matches: true }));

        expect(sortableTransition()).toBeNull();
    });
});
