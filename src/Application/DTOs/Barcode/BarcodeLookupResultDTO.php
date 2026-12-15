<?php

declare(strict_types=1);

namespace Modules\Inventory\Application\DTOs\Barcode;

use Modules\Inventory\Domain\Entities\InventoryItem;
use Modules\Inventory\Domain\Enums\BarcodeLookupOutcome;

/**
 * What a barcode found: `barcode` is the code as it is kept (null when it is none), `item` the
 * item that already has it, `book` what Open Library says of it
 */
final readonly class BarcodeLookupResultDTO
{
    public function __construct(
        public BarcodeLookupOutcome $outcome,
        public ?string $barcode = null,
        public ?InventoryItem $item = null,
        public ?BookDTO $book = null,
    ) {}
}
