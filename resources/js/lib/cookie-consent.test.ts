import { beforeEach, describe, expect, it } from 'vite-plus/test';
import type { AnalyticsProvider } from './analytics';
import {
    configureAnalytics,
    resetAnalytics,
    setAnalyticsConsent,
    trackPageview,
} from './analytics';
import {
    closeCookieSettings,
    cookieMaxAgeSeconds,
    cookieName,
    cookieSettingsOpen,
    openCookieSettings,
    subscribeCookieSettings,
    writeConsent,
} from './cookie-consent';

function stubBrowser(protocol: string) {
    const jar: string[] = [];

    Object.defineProperty(globalThis, 'document', {
        configurable: true,
        value: {
            get cookie() {
                return jar.join('; ');
            },
            set cookie(value: string) {
                jar.push(value);
            },
        },
    });
    Object.defineProperty(globalThis, 'window', {
        configurable: true,
        value: { location: { protocol } },
    });

    return jar;
}

function fakeProvider() {
    const captured: string[] = [];
    const provider: AnalyticsProvider = {
        capture: (event) => captured.push(event),
        identify: () => undefined,
        group: () => undefined,
        reset: () => undefined,
    };

    return { provider, captured };
}

beforeEach(() => {
    configureAnalytics(null, false);
    setAnalyticsConsent(false);
    resetAnalytics();
    closeCookieSettings();
});

describe('cookie consent', () => {
    it('writes a lax first-party cookie and opens the browser gate on granted', () => {
        const jar = stubBrowser('http:');
        const { provider, captured } = fakeProvider();
        configureAnalytics(provider, false);

        writeConsent('granted');
        trackPageview('/');

        expect(jar).toEqual([
            `${cookieName}=granted; path=/; max-age=${cookieMaxAgeSeconds}; SameSite=Lax`,
        ]);
        expect(captured).toEqual(['$pageview']);
    });

    it('marks the cookie secure on https and keeps the gate closed on denied', () => {
        const jar = stubBrowser('https:');
        const { provider, captured } = fakeProvider();
        configureAnalytics(provider, false);

        writeConsent('denied');
        trackPageview('/');

        expect(jar[0]).toContain('=denied;');
        expect(jar[0]).toContain('; Secure');
        expect(captured).toEqual([]);
    });

    it('closes the gate again when the answer changes to denied', () => {
        stubBrowser('http:');
        const { provider, captured } = fakeProvider();
        configureAnalytics(provider, false);

        writeConsent('granted');
        writeConsent('denied');
        trackPageview('/');

        expect(captured).toEqual([]);
    });

    it('tells subscribers when the settings open and close', () => {
        stubBrowser('http:');
        let calls = 0;
        const unsubscribe = subscribeCookieSettings(() => {
            calls += 1;
        });

        openCookieSettings();
        expect(cookieSettingsOpen()).toBe(true);

        writeConsent('granted');
        expect(cookieSettingsOpen()).toBe(false);

        unsubscribe();
        openCookieSettings();

        expect(calls).toBe(2);
    });
});
