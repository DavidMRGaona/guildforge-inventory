<?php

declare(strict_types=1);

namespace Modules\Inventory\Application\DTOs\Import;

use Modules\Inventory\Application\DTOs\InventoryTotalsDTO;
use Modules\Inventory\Domain\Enums\DateRefusal;
use Modules\Inventory\Domain\Enums\ImportColumn;

/**
 * What importing a file would do now: what stops it, what it would create and what it adds up
 * to. Only shown: the import reads the file and checks it all again.
 */
final readonly class ItemImportPreviewDTO
{
    /**
     * @param  list<ItemImportProblemDTO>  $problems  in the order of the file, row by row
     * @param  list<ImportColumn>  $missingColumns  required columns the file has no header for
     * @param  list<string>  $repeatedColumns  headers naming a column an earlier header names
     * @param  list<string>  $unknownColumns  headers naming no column: their cells are left out
     * @param  list<string>  $newCategories  categories that do not exist and would be created, as first written
     * @param  list<string>  $newLocations  locations that do not exist and would be created, as first written
     * @param  InventoryTotalsDTO  $totals  of the rows without problems
     * @param  DateRefusal|null  $importDateRefusal  why the movements cannot be dated today, if they cannot
     * @param  bool  $totalTooHigh  whether the rows add up to more than an amount holds; the total then stops short of it
     */
    public function __construct(
        public array $problems,
        public array $missingColumns,
        public array $repeatedColumns,
        public array $unknownColumns,
        public array $newCategories,
        public array $newLocations,
        public InventoryTotalsDTO $totals,
        public ?DateRefusal $importDateRefusal = null,
        public bool $totalTooHigh = false,
    ) {}

    /**
     * Only a file without a single problem is imported: all or nothing
     */
    public function canImport(): bool
    {
        return $this->problems === []
            && $this->missingColumns === []
            && $this->repeatedColumns === []
            && ! $this->importDateRefusal instanceof DateRefusal
            && ! $this->totalTooHigh
            && $this->totals->items > 0;
    }
}
