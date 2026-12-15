import { resolve } from 'path';
import { defineModuleConfig } from '../../vite.module.config.ts';

const config = defineModuleConfig({ name: 'inventory', root: import.meta.dirname });

// One entry more than the core's configuration discovers: the panel's barcode scanner. The core
// builds only Vue pages and components for the site, and the panel has neither Vue nor the import
// map, so the scanner is a plain script of its own (resources/js/panel/barcodeScanner.ts) that
// bundles ZXing. The item form loads it on the create and edit pages only, from the manifest
// (src/Filament/Support/BarcodeScannerAsset.php); without a build the field still takes a typed code.
const rolldownOptions = config.build?.rolldownOptions ?? {};
const input = rolldownOptions.input;

rolldownOptions.input = {
    ...(typeof input === 'object' && !Array.isArray(input) ? input : {}),
    'resources/js/panel/barcodeScanner': resolve(import.meta.dirname, 'resources/js/panel/barcodeScanner.ts'),
};
config.build = { ...config.build, rolldownOptions };

export default config;
