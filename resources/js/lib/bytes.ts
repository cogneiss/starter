const UNITS = ['B', 'KB', 'MB', 'GB', 'TB'];

/**
 * A byte count as a short human size: 1024 is "1 KB", 1.5 MB is "1.5 MB".
 */
export function formatBytes(bytes: number): string {
    if (bytes < 1024) {
        return `${bytes} B`;
    }

    const exponent = Math.min(
        Math.floor(Math.log(bytes) / Math.log(1024)),
        UNITS.length - 1,
    );
    const value = bytes / 1024 ** exponent;

    return `${Number(value.toFixed(1))} ${UNITS[exponent]}`;
}
