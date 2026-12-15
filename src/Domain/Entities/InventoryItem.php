<?php

declare(strict_types=1);

namespace Modules\Inventory\Domain\Entities;

use InvalidArgumentException;
use Modules\Inventory\Domain\ValueObjects\ItemDetails;
use Modules\Inventory\Domain\ValueObjects\Money;

/**
 * An asset of the association, one per acquisition: ten chairs bought another day at another
 * price are another item. Its details may be corrected; its location and its quantity in force
 * only change through movements, and the units it was acquired with never change.
 */
final class InventoryItem
{
    /**
     * @throws InvalidArgumentException when a quantity is out of range
     */
    private function __construct(
        public readonly string $id,
        public private(set) ItemDetails $details,
        public readonly string $locationId,
        public readonly int $quantity,
        public readonly int $initialQuantity,
        public readonly ?string $createdBy,
    ) {
        if ($initialQuantity < 1) {
            throw new InvalidArgumentException('An item is acquired with at least one unit');
        }

        if ($quantity < 0) {
            throw new InvalidArgumentException('The units in force of an item cannot be negative');
        }
    }

    /**
     * A new item, with every unit it was acquired with in force
     *
     * @throws InvalidArgumentException when fewer than one unit is acquired
     */
    public static function acquire(string $id, ItemDetails $details, string $locationId, int $initialQuantity, ?string $createdBy): self
    {
        return new self($id, $details, $locationId, $initialQuantity, $initialQuantity, $createdBy);
    }

    /**
     * An item as it was stored
     *
     * @throws InvalidArgumentException when a quantity is out of range
     */
    public static function restore(string $id, ItemDetails $details, string $locationId, int $quantity, int $initialQuantity, ?string $createdBy): self
    {
        return new self($id, $details, $locationId, $quantity, $initialQuantity, $createdBy);
    }

    /**
     * Replaces the details and says which fields changed, before and after
     *
     * @return array<string, array{from: string|null, to: string|null}>
     */
    public function revise(ItemDetails $details): array
    {
        $changes = $details->differencesFrom($this->details);
        $this->details = $details;

        return $changes;
    }

    /**
     * In force while any unit is
     */
    public function isInForce(): bool
    {
        return $this->quantity > 0;
    }

    /**
     * The units in force times the unit value; null while the item is not valued, never 0
     */
    public function totalValue(): ?Money
    {
        return $this->details->unitValue?->times($this->quantity);
    }
}
