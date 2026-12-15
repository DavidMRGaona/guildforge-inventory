/**
 * What the barcode scanner of the item form needs besides the camera: its texts, read from the
 * page, and which of them explains why the camera could not be opened.
 */

export const TEXT_KEYS = [
    'title',
    'hint',
    'close',
    'insecure',
    'unsupported',
    'denied',
    'no_camera',
    'failed',
] as const;

export type ScannerTextKey = (typeof TEXT_KEYS)[number];

export type ScannerTexts = Record<ScannerTextKey, string>;

/** Why the camera could not be used, as the dialog says it */
export type ScannerProblem = 'insecure' | 'unsupported' | 'denied' | 'no_camera' | 'failed';

/**
 * The texts the page wrote for the dialog (`data-inventory-barcode-scanner`, JSON), or null when
 * any is missing: the dialog never shows a key instead of a sentence.
 */
export function readTexts(element: Element | null): ScannerTexts | null {
    const raw = element?.getAttribute('data-inventory-barcode-scanner');
    if (raw === null || raw === undefined) {
        return null;
    }

    let parsed: unknown;
    try {
        parsed = JSON.parse(raw);
    } catch {
        return null;
    }

    if (typeof parsed !== 'object' || parsed === null) {
        return null;
    }

    const texts: Partial<ScannerTexts> = {};
    for (const key of TEXT_KEYS) {
        const value: unknown = (parsed as Record<string, unknown>)[key];
        if (typeof value !== 'string' || value === '') {
            return null;
        }
        texts[key] = value;
    }

    return texts as ScannerTexts;
}

/**
 * What stops the camera before asking for it: only a secure page may use it, and only a browser
 * that offers it
 */
export function problemBeforeAsking(
    secureContext: boolean,
    canAsk: boolean
): ScannerProblem | null {
    if (!secureContext) {
        return 'insecure';
    }

    return canAsk ? null : 'unsupported';
}

/**
 * The reason a refused `getUserMedia()` gives, by the name of its error
 */
export function problemFromError(error: unknown): ScannerProblem {
    const name = error instanceof Error || error instanceof DOMException ? error.name : '';

    switch (name) {
        case 'NotAllowedError':
        case 'SecurityError':
            return 'denied';
        case 'NotFoundError':
        case 'OverconstrainedError':
        case 'DevicesNotFoundError':
            return 'no_camera';
        default:
            return 'failed';
    }
}
