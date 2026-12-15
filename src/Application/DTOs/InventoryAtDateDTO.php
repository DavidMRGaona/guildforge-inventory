<?php

declare(strict_types=1);

namespace Modules\Inventory\Application\DTOs;

use Modules\Inventory\Domain\ValueObjects\ClosedItem;

/**
 * The inventory as it stood on a day: the items in force then, as a closing copies them, and
 * what is worth telling before closing it
 */
final readonly class InventoryAtDateDTO
{
    /**
     * @param  list<ClosedItem>  $items  the items acquired by then (or on an unknown day) with units in force then
     * @param  list<string>  $laterMovements  names of those items whose units or location changed after the day
     * @param  list<string>  $acquiredLater  names of the items acquired after the day, which are left out
     */
    public function __construct(
        public array $items,
        public array $laterMovements,
        public array $acquiredLater,
    ) {}
}
