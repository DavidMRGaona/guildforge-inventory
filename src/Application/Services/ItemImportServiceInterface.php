<?php

declare(strict_types=1);

namespace Modules\Inventory\Application\Services;

use App\Application\Spreadsheets\DTOs\SpreadsheetDTO;
use Modules\Inventory\Application\DTOs\Import\ItemImportPreviewDTO;
use Modules\Inventory\Application\DTOs\Import\ItemImportResultDTO;
use Modules\Inventory\Domain\Exceptions\ItemImportFailedException;

/**
 * Brings in an inventory kept in a spreadsheet. A row is an item, with the template's columns
 * named in Spanish (or in the language shown): conditions and acquisition types by their name,
 * dates as AAAA-MM-DD or DD/MM/AAAA and never after today, amounts with a comma or a point and
 * no thousands separator. Date and value may be empty, as when adding an item by hand; the
 * acquisition date may be any past day, before an approved closing too, since this is the
 * initial load.
 */
interface ItemImportServiceInterface
{
    /** Rows of data a file may have */
    public const int MAX_ROWS = 2000;

    /** Size of a file */
    public const int MAX_BYTES = 2 * 1024 * 1024;

    /**
     * What importing the rows would do now. Categories and locations are compared by name without
     * capitals or surrounding spaces, against those stored and within the file.
     */
    public function preview(SpreadsheetDTO $sheet): ItemImportPreviewDTO;

    /**
     * Checks every row again and, only when none has a problem, writes it all in one transaction:
     * the missing categories and locations, and each item with every unit in force and an
     * `imported` movement dated today in the display zone, the day it was registered, whatever
     * its acquisition date. Nothing is written otherwise.
     *
     * @throws ItemImportFailedException when the writing fails: nothing of it is kept
     */
    public function import(SpreadsheetDTO $sheet, ?string $actorId): ItemImportResultDTO;
}
