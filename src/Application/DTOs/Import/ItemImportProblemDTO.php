<?php

declare(strict_types=1);

namespace Modules\Inventory\Application\DTOs\Import;

use Modules\Inventory\Domain\Enums\ImportColumn;
use Modules\Inventory\Domain\Enums\ImportProblem;

/**
 * A cell that cannot be taken: where it is and what is wrong, never what it holds
 */
final readonly class ItemImportProblemDTO
{
    /**
     * @param  int  $row  The row of the file, as a spreadsheet program numbers it (the header is 1)
     * @param  int|null  $max  The characters the field holds, for a text too long
     */
    public function __construct(
        public int $row,
        public ImportColumn $column,
        public ImportProblem $problem,
        public ?int $max = null,
    ) {}
}
