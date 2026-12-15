<?php

declare(strict_types=1);

namespace Modules\Inventory\Infrastructure\Services\Import;

use App\Application\Spreadsheets\DTOs\SpreadsheetDTO;
use App\Application\Spreadsheets\DTOs\SpreadsheetLimitsDTO;
use App\Application\Spreadsheets\Services\SpreadsheetReaderInterface;
use App\Domain\Spreadsheets\Exceptions\SpreadsheetReadException;
use Modules\Inventory\Application\DTOs\Import\ItemImportPreviewDTO;
use Modules\Inventory\Application\Services\ItemImportServiceInterface;

/**
 * Reads an uploaded `.csv` or `.xlsx` with the core's reader, within the import's limits, and
 * previews it. Bound per request, so a file read and previewed several times in one request (the
 * field's check, the preview and the import button) is read and previewed once; the next request
 * reads it again, so nothing outlives the request it was worked out in. The import itself never
 * takes the preview from here: it checks the rows again.
 */
final class ItemImportSpreadsheet
{
    /** @var array<string, SpreadsheetDTO> */
    private array $read = [];

    /** @var array<string, ItemImportPreviewDTO> */
    private array $previews = [];

    public function __construct(
        private readonly SpreadsheetReaderInterface $reader,
        private readonly ItemImportServiceInterface $imports,
    ) {}

    /**
     * What importing the file would do now
     *
     * @throws SpreadsheetReadException when the file cannot be read as a spreadsheet
     */
    public function preview(string $path): ItemImportPreviewDTO
    {
        $key = $this->keyOf($path);
        $sheet = $this->read($path);

        if ($key === null) {
            return $this->imports->preview($sheet);
        }

        return $this->previews[$key] ??= $this->imports->preview($sheet);
    }

    /**
     * @throws SpreadsheetReadException when the file cannot be read as a spreadsheet
     */
    public function read(string $path): SpreadsheetDTO
    {
        $key = $this->keyOf($path);

        if ($key !== null && array_key_exists($key, $this->read)) {
            return $this->read[$key];
        }

        $sheet = $this->reader->read($path, new SpreadsheetLimitsDTO(
            maxRows: ItemImportServiceInterface::MAX_ROWS,
            maxBytes: ItemImportServiceInterface::MAX_BYTES,
        ));

        if ($key !== null) {
            $this->read[$key] = $sheet;
        }

        return $sheet;
    }

    /** The file as it is now, so another file left under the same path is read again */
    private function keyOf(string $path): ?string
    {
        clearstatcache(true, $path);
        $size = @filesize($path);
        $modified = @filemtime($path);

        return $size === false || $modified === false ? null : $path.'|'.$size.'|'.$modified;
    }
}
