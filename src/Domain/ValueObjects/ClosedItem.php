<?php

declare(strict_types=1);

namespace Modules\Inventory\Domain\ValueObjects;

use DateTimeImmutable;

/**
 * An item as a closing copies it: what it was on the closing day, with the names of its category
 * and location as text, so the copy reads the same whatever happens to the item, the catalogues
 * or the schema afterwards. `itemId` only links to the live item while it exists.
 */
final readonly class ClosedItem
{
    public function __construct(
        public ?string $itemId,
        public string $name,
        public ?string $description,
        public string $categoryName,
        public string $locationName,
        public int $quantity,
        public string $condition,
        public string $acquisitionType,
        public ?DateTimeImmutable $acquiredOn,
        public ?Money $unitValue,
        public ?string $voucherReference,
        public ?Money $bookValue,
        public ?string $encumbrances,
    ) {}

    /**
     * The units then times the unit value; null while the item is not valued, never 0
     */
    public function totalValue(): ?Money
    {
        return $this->unitValue?->times($this->quantity);
    }
}
