import { describe, expect, it } from 'vitest';
import {
    problemBeforeAsking,
    problemFromError,
    readTexts,
    TEXT_KEYS,
} from '../../../resources/js/scanner/scannerSupport';

function element(value: string | null): Element {
    const div = document.createElement('div');
    if (value !== null) {
        div.setAttribute('data-inventory-barcode-scanner', value);
    }

    return div;
}

const complete = Object.fromEntries(TEXT_KEYS.map((key) => [key, `Texto ${key}`]));

describe('readTexts', () => {
    it('reads every text the page wrote', () => {
        expect(readTexts(element(JSON.stringify(complete)))).toEqual(complete);
    });

    it('refuses texts with any missing, empty or not a string', () => {
        expect(readTexts(element(JSON.stringify({ ...complete, denied: '' })))).toBeNull();
        expect(readTexts(element(JSON.stringify({ ...complete, failed: 3 })))).toBeNull();
        const withoutHint = Object.fromEntries(
            Object.entries(complete).filter(([key]) => key !== 'hint')
        );
        expect(readTexts(element(JSON.stringify(withoutHint)))).toBeNull();
    });

    it('refuses what is not a JSON object, or no element at all', () => {
        expect(readTexts(element('{"title":'))).toBeNull();
        expect(readTexts(element('"texto"'))).toBeNull();
        expect(readTexts(element('null'))).toBeNull();
        expect(readTexts(element(null))).toBeNull();
        expect(readTexts(null)).toBeNull();
    });
});

describe('problemBeforeAsking', () => {
    it('needs a secure page first, then a browser that offers the camera', () => {
        expect(problemBeforeAsking(false, true)).toBe('insecure');
        expect(problemBeforeAsking(true, false)).toBe('unsupported');
        expect(problemBeforeAsking(true, true)).toBeNull();
    });
});

describe('problemFromError', () => {
    it('tells a refused permission from a missing camera and anything else', () => {
        expect(problemFromError(new DOMException('no', 'NotAllowedError'))).toBe('denied');
        expect(problemFromError(new DOMException('no', 'SecurityError'))).toBe('denied');
        expect(problemFromError(new DOMException('none', 'NotFoundError'))).toBe('no_camera');
        expect(problemFromError(new DOMException('none', 'OverconstrainedError'))).toBe(
            'no_camera'
        );
        expect(problemFromError(new DOMException('busy', 'NotReadableError'))).toBe('failed');
        expect(problemFromError('texto')).toBe('failed');
    });
});
