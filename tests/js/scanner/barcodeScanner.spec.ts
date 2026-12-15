import { describe, expect, it } from 'vitest';

describe('scan', () => {
    it('rejects when the field has no readable texts, so the page can say the scanner is unavailable', async () => {
        document.body.innerHTML = '<input data-inventory-barcode-scanner="not json">';
        await import('../../../resources/js/panel/barcodeScanner');

        await expect(window.inventoryBarcodeScanner?.scan()).rejects.toThrow();
    });
});
