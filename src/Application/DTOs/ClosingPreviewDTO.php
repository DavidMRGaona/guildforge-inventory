<?php

declare(strict_types=1);

namespace Modules\Inventory\Application\DTOs;

use Modules\Inventory\Domain\ValueObjects\Money;

/**
 * What closing the inventory on a day would copy, told before closing it. The value sums only
 * the valued items; the others are counted apart, never as 0 €. A value past what an integer of
 * cents holds is null: the closing would be refused.
 */
final readonly class ClosingPreviewDTO
{
    /**
     * @param  list<string>  $laterMovements  names of the items whose units or location changed after the day:
     *                                        the closing copies them as they were then
     * @param  list<string>  $acquiredLater  names of the items acquired after the day, which are left out
     */
    public function __construct(
        public int $items,
        public int $units,
        public ?Money $value,
        public int $unvalued,
        public array $laterMovements,
        public array $acquiredLater,
    ) {}
}
