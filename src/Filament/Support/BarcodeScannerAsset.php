<?php

declare(strict_types=1);

namespace Modules\Inventory\Filament\Support;

/**
 * The module's barcode scanner, a script built with the module (resources/js/panel) that reads a
 * code with the camera in the browser and hands it to the page. The core loads it on the create
 * and edit pages only (InventoryServiceProvider::registerPanelScripts()), which are the ones that
 * open the camera (AllowCameraOnThisPage); this class only gives the field what the script uses.
 */
final class BarcodeScannerAsset
{
    /** What the script puts on `window` */
    public const string GLOBAL = 'inventoryBarcodeScanner';

    /** The attribute of the field the script reads its texts from (JSON) */
    public const string TEXTS_ATTRIBUTE = 'data-inventory-barcode-scanner';

    /**
     * What «Escanear» runs in the browser: the scanner answers with the code read (or nothing,
     * when closed or refused, having said why), and the page looks it up on the server. Without
     * the script, or when it cannot read its texts, the page says the scanner is not available.
     */
    public static function clickHandler(): string
    {
        return sprintf(
            'window.%1$s ? window.%1$s.scan().then((code) => { if (code) { $wire.lookUpBarcode(code) } }).catch(() => $wire.scannerUnavailable()) : $wire.scannerUnavailable()',
            self::GLOBAL,
        );
    }

    /**
     * The texts of the dialog the script opens, as JSON escaped for the field's attribute (the
     * attribute bag writes a value as it is given, so the quotes must already be entities)
     */
    public static function texts(): string
    {
        $texts = [];

        foreach (['title', 'hint', 'close', 'insecure', 'unsupported', 'denied', 'no_camera', 'failed'] as $key) {
            $texts[$key] = (string) __('inventory::messages.items.barcode.scanner.'.$key);
        }

        return e(json_encode($texts, JSON_THROW_ON_ERROR));
    }
}
