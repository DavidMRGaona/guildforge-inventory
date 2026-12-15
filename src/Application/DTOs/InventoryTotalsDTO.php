<?php

declare(strict_types=1);

namespace Modules\Inventory\Application\DTOs;

use Modules\Inventory\Domain\ValueObjects\Money;

/**
 * What a set of items adds up to. The value sums only the items with a unit value; those
 * without one are counted apart and never as 0 €. A value past what an integer of cents holds
 * is null: told as out of range, never cut.
 */
final readonly class InventoryTotalsDTO
{
    public function __construct(
        public int $items,
        public int $units,
        public ?Money $value,
        public int $unvalued,
    ) {}

    public function valued(): int
    {
        return $this->items - $this->unvalued;
    }
}
