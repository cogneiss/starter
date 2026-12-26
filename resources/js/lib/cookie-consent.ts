import { setAnalyticsConsent } from '@/lib/analytics';

export const cookieName = 'cookie_consent';

/** The answer is kept for 180 days. */
export const cookieMaxAgeSeconds = 180 * 24 * 60 * 60;

export type ConsentChoice = 'granted' | 'denied';

let reopened = false;
const listeners = new Set<() => void>();

function notify(): void {
    listeners.forEach((listener) => listener());
}

/**
 * Store the answer in a first-party cookie the server reads too, and open or
 * close the browser gate to match.
 */
export function writeConsent(choice: ConsentChoice): void {
    const secure = window.location.protocol === 'https:' ? '; Secure' : '';

    document.cookie = `${cookieName}=${choice}; path=/; max-age=${cookieMaxAgeSeconds}; SameSite=Lax${secure}`;
    setAnalyticsConsent(choice === 'granted');
    closeCookieSettings();
}

export function openCookieSettings(): void {
    reopened = true;
    notify();
}

export function closeCookieSettings(): void {
    reopened = false;
    notify();
}

export function subscribeCookieSettings(listener: () => void): () => void {
    listeners.add(listener);

    return () => {
        listeners.delete(listener);
    };
}

export function cookieSettingsOpen(): boolean {
    return reopened;
}
