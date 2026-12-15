/**
 * The barcode scanner of the item form in the panel. The core loads it (registerPanelScripts) on
 * the create and edit pages of an item, which are the only ones the camera is open on. `scan()`
 * rejects when the field's texts cannot be read (the page then says the scanner is not available), opens a dialog, asks for the
 * rear camera only then, reads EAN-13, EAN-8 and UPC-A codes in the page (iOS Safari has no
 * BarcodeDetector, so the reading is ZXing's) and answers with the code, or null when the dialog
 * is closed or the camera cannot be used, having said why. The camera stops as soon as a code is
 * read or the dialog closes. Only the decoded code leaves the browser: no image does.
 */
import { BrowserMultiFormatReader, type IScannerControls } from '@zxing/browser';
import { BarcodeFormat, DecodeHintType } from '@zxing/library';
import {
    problemBeforeAsking,
    problemFromError,
    readTexts,
    type ScannerProblem,
    type ScannerTexts,
} from '../scanner/scannerSupport';

interface InventoryBarcodeScanner {
    scan(): Promise<string | null>;
}

declare global {
    interface Window {
        inventoryBarcodeScanner?: InventoryBarcodeScanner;
    }
}

/** The codes items carry: books (ISBN as EAN-13) and products */
const FORMATS = [BarcodeFormat.EAN_13, BarcodeFormat.EAN_8, BarcodeFormat.UPC_A];

/** Pause between two attempts at reading a frame, so a phone does not heat up */
const ATTEMPT_DELAY_MS = 150;

let open = false;

function isDark(): boolean {
    return document.documentElement.classList.contains('dark');
}

function styled<K extends keyof HTMLElementTagNameMap>(
    tag: K,
    style: Partial<CSSStyleDeclaration>,
    text?: string
): HTMLElementTagNameMap[K] {
    const element = document.createElement(tag);
    Object.assign(element.style, style);
    if (text !== undefined) {
        element.textContent = text;
    }

    return element;
}

interface ScannerDialog {
    dialog: HTMLDialogElement;
    video: HTMLVideoElement;
    status: HTMLParagraphElement;
}

/**
 * The dialog, built with text nodes only: nothing the page or a code says is read as HTML
 */
function buildDialog(texts: ScannerTexts): ScannerDialog {
    const dark = isDark();
    const dialog = styled('dialog', {
        width: 'min(28rem, calc(100vw - 2rem))',
        padding: '1.25rem',
        border: 'none',
        borderRadius: '0.75rem',
        background: dark ? '#282624' : '#ffffff',
        color: dark ? '#f5f5f4' : '#1c1917',
        boxShadow: '0 20px 25px -5px rgb(0 0 0 / 0.25)',
    });
    dialog.setAttribute('aria-labelledby', 'inventory-barcode-scanner-title');

    const heading = styled(
        'h2',
        { margin: '0 0 0.5rem', fontSize: '1.125rem', fontWeight: '600' },
        texts.title
    );
    heading.id = 'inventory-barcode-scanner-title';

    const hint = styled('p', { margin: '0 0 0.75rem', fontSize: '0.875rem' }, texts.hint);

    const video = styled('video', {
        display: 'block',
        width: '100%',
        aspectRatio: '4 / 3',
        objectFit: 'cover',
        borderRadius: '0.5rem',
        background: '#000000',
    });
    // Inline on iOS, never full screen, and silent so it may play without a gesture of its own
    video.setAttribute('playsinline', '');
    video.muted = true;
    video.setAttribute('aria-hidden', 'true');

    const status = styled('p', { margin: '0.75rem 0 0', fontSize: '0.875rem', fontWeight: '500' });
    status.setAttribute('role', 'status');

    const close = styled(
        'button',
        {
            marginTop: '1rem',
            width: '100%',
            padding: '0.625rem 1rem',
            borderRadius: '0.5rem',
            border: `1px solid ${dark ? '#3b3b3b' : '#d6d3d1'}`,
            background: 'transparent',
            color: 'inherit',
            fontWeight: '600',
            cursor: 'pointer',
        },
        texts.close
    );
    close.type = 'button';
    close.addEventListener('click', () => dialog.close());

    dialog.append(heading, hint, video, status, close);

    return { dialog, video, status };
}

function scan(): Promise<string | null> {
    const texts = readTexts(document.querySelector('[data-inventory-barcode-scanner]'));
    // Without its texts the dialog cannot say anything: the page tells the person instead
    if (texts === null) {
        return Promise.reject(new Error('The scanner texts are missing'));
    }
    // A dialog already open: nothing more opens
    if (open) {
        return Promise.resolve(null);
    }

    open = true;
    const { dialog, video, status } = buildDialog(texts);
    document.body.append(dialog);

    return new Promise((resolve) => {
        let controls: IScannerControls | null = null;
        let code: string | null = null;
        let closed = false;

        const stopCamera = (): void => {
            controls?.stop();
            controls = null;
            // A stream asked for while the dialog closed is stopped too
            const stream = video.srcObject;
            if (stream instanceof MediaStream) {
                stream.getTracks().forEach((track) => track.stop());
            }
            video.srcObject = null;
        };

        const onHidden = (): void => {
            if (document.visibilityState === 'hidden') {
                dialog.close();
            }
        };

        const say = (problem: ScannerProblem): void => {
            stopCamera();
            status.textContent = texts[problem];
            video.style.display = 'none';
        };

        dialog.addEventListener('close', () => {
            closed = true;
            open = false;
            stopCamera();
            document.removeEventListener('visibilitychange', onHidden);
            dialog.remove();
            resolve(code);
        });
        document.addEventListener('visibilitychange', onHidden);
        dialog.showModal();

        const problem = problemBeforeAsking(
            window.isSecureContext,
            typeof navigator.mediaDevices?.getUserMedia === 'function'
        );
        if (problem !== null) {
            say(problem);

            return;
        }

        const hints = new Map<DecodeHintType, unknown>([
            [DecodeHintType.POSSIBLE_FORMATS, FORMATS],
        ]);
        const reader = new BrowserMultiFormatReader(hints, {
            delayBetweenScanAttempts: ATTEMPT_DELAY_MS,
        });

        reader
            .decodeFromConstraints(
                { audio: false, video: { facingMode: { ideal: 'environment' } } },
                video,
                (result, _error, scanControls) => {
                    if (result === undefined || closed) {
                        return;
                    }
                    code = result.getText();
                    scanControls.stop();
                    dialog.close();
                }
            )
            .then((started) => {
                controls = started;
                // Closed while the camera was starting: it stops at once
                if (closed) {
                    stopCamera();
                }
            })
            .catch((error: unknown) => {
                if (!closed) {
                    say(problemFromError(error));
                }
            });
    });
}

window.inventoryBarcodeScanner = { scan };
