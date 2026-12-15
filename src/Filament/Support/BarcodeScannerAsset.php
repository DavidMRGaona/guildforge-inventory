<?php

declare(strict_types=1);

namespace Modules\Inventory\Filament\Support;

/**
 * The module's barcode scanner, a script built with the module (resources/js/panel) that reads a
 * code with the camera in the browser and hands it to the page. Loaded by the item form only, so
 * only on the create and edit pages, which open the camera (AllowCameraOnThisPage); every other
 * page never loads it.
 */
final class BarcodeScannerAsset
{
    /** The entry, as the module's build manifest names it */
    public const string ENTRY = 'resources/js/panel/barcodeScanner.ts';

    /** What the script puts on `window` */
    public const string GLOBAL = 'inventoryBarcodeScanner';

    /** The view the form loads it with */
    public const string VIEW = 'inventory::filament.barcode-scanner';

    private const string MODULE = 'inventory';

    /**
     * What «Escanear» runs in the browser: the scanner answers with the code read (or nothing,
     * when closed or refused, having said why), and the page looks it up on the server. Without
     * the script the page says the scanner is not available.
     */
    public static function clickHandler(): string
    {
        return sprintf(
            'window.%1$s ? window.%1$s.scan().then((code) => { if (code) { $wire.lookUpBarcode(code) } }) : $wire.scannerUnavailable()',
            self::GLOBAL,
        );
    }

    /**
     * @return array{script: string|null, texts: array<string, string>}
     */
    public static function viewData(): array
    {
        $texts = [];

        foreach (['title', 'hint', 'close', 'insecure', 'unsupported', 'denied', 'no_camera', 'failed'] as $key) {
            $texts[$key] = (string) __('inventory::messages.items.barcode.scanner.'.$key);
        }

        return ['script' => self::url(), 'texts' => $texts];
    }

    /**
     * The built script, from the module's manifest; under the development server, its source.
     * Null when it has not been built.
     */
    public static function url(): ?string
    {
        $hot = public_path('hot');

        if (is_file($hot)) {
            $server = rtrim(trim((string) file_get_contents($hot)), '/');

            return $server === '' ? null : $server.'/modules/'.self::MODULE.'/'.self::ENTRY;
        }

        $manifest = public_path('build/modules/'.self::MODULE.'/manifest.json');
        $contents = is_file($manifest) ? file_get_contents($manifest) : false;
        $entries = is_string($contents) ? json_decode($contents, true) : null;
        $file = is_array($entries) && is_array($entries[self::ENTRY] ?? null) ? ($entries[self::ENTRY]['file'] ?? null) : null;

        return is_string($file) && $file !== '' && ! str_contains($file, '..')
            ? '/build/modules/'.self::MODULE.'/'.ltrim($file, '/')
            : null;
    }
}
