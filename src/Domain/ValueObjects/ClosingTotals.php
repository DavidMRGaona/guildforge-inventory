<?php

declare(strict_types=1);

namespace Modules\Inventory\Domain\ValueObjects;

/**
 * What a closing's copy of the items adds up to, as the closing and its preview work it out. The
 * value sums only the valued items, through CentsSum: it never turns into a float, and past what
 * an integer holds it is out of range. The others are counted apart, never as 0 €.
 */
final readonly class ClosingTotals
{
    private function __construct(
        public int $items,
        public int $units,
        public CentsSum $value,
        public int $unvalued,
    ) {}

    /**
     * @param  list<ClosedItem>  $items
     */
    public static function of(array $items): self
    {
        $value = CentsSum::zero();
        $units = 0;
        $unvalued = 0;

        foreach ($items as $item) {
            $units += $item->quantity;

            if ($item->unitValue instanceof Money) {
                // Never through totalValue(): a copy may hold more units than an item does now
                $value = $value->plusSum(CentsSum::product($item->unitValue->cents, $item->quantity));
            } else {
                $unvalued++;
            }
        }

        return new self(count($items), $units, $value, $unvalued);
    }
}
