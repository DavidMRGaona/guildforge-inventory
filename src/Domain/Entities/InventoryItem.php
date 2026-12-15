<?php

declare(strict_types=1);

namespace Modules\Inventory\Domain\Entities;

use InvalidArgumentException;
use Modules\Inventory\Domain\Enums\MovementRefusal;
use Modules\Inventory\Domain\Exceptions\ItemValueTooHighException;
use Modules\Inventory\Domain\Exceptions\MovementRefusedException;
use Modules\Inventory\Domain\ValueObjects\ItemDetails;
use Modules\Inventory\Domain\ValueObjects\Money;

/**
 * An asset of the association, one per acquisition: ten chairs bought another day at another
 * price are another item. Its details may be corrected; its location and its quantity in force
 * only change through retirements, relocations and count adjustments, each recorded as a
 * movement, and the units it was acquired with never change. It holds at most MAX_UNITS units, and
 * its units in force times its unit value are never worth more than an amount holds
 * (Money::MAX_CENTS), so the total of any inventory fits in an integer of cents.
 */
final class InventoryItem
{
    /** Units an item may hold: what the forms and the import accept */
    public const int MAX_UNITS = 100_000;

    /**
     * @throws InvalidArgumentException when a quantity is out of range
     * @throws ItemValueTooHighException when the units in force are worth more than an amount holds
     */
    private function __construct(
        public readonly string $id,
        public private(set) ItemDetails $details,
        public private(set) string $locationId,
        public private(set) int $quantity,
        public readonly int $initialQuantity,
        public readonly ?string $createdBy,
    ) {
        if ($initialQuantity < 1 || $initialQuantity > self::MAX_UNITS) {
            throw new InvalidArgumentException('An item is acquired with 1 to '.self::MAX_UNITS.' units');
        }

        if ($quantity < 0 || $quantity > self::MAX_UNITS) {
            throw new InvalidArgumentException('The units in force of an item are 0 to '.self::MAX_UNITS);
        }

        $this->assertFits($details, $quantity);
    }

    /**
     * The most units an item worth this much a unit may hold: MAX_UNITS, or fewer when more would
     * be worth more than an amount holds
     */
    public static function maxUnitsFor(?Money $unitValue): int
    {
        if (! $unitValue instanceof Money || $unitValue->cents === 0) {
            return self::MAX_UNITS;
        }

        return min(self::MAX_UNITS, intdiv(Money::MAX_CENTS, $unitValue->cents));
    }

    /**
     * A new item, with every unit it was acquired with in force
     *
     * @throws InvalidArgumentException when fewer than one unit or more than MAX_UNITS are acquired
     * @throws ItemValueTooHighException when they are worth more than an amount holds
     */
    public static function acquire(string $id, ItemDetails $details, string $locationId, int $initialQuantity, ?string $createdBy): self
    {
        return new self($id, $details, $locationId, $initialQuantity, $initialQuantity, $createdBy);
    }

    /**
     * An item as it was stored
     *
     * @throws InvalidArgumentException when a quantity is out of range
     * @throws ItemValueTooHighException when the units in force are worth more than an amount holds
     */
    public static function restore(string $id, ItemDetails $details, string $locationId, int $quantity, int $initialQuantity, ?string $createdBy): self
    {
        return new self($id, $details, $locationId, $quantity, $initialQuantity, $createdBy);
    }

    /**
     * Replaces the details and says which fields changed, before and after
     *
     * @return array<string, array{from: string|null, to: string|null}>
     *
     * @throws ItemValueTooHighException when the new unit value makes the units in force worth more than an amount holds
     */
    public function revise(ItemDetails $details): array
    {
        $this->assertFits($details, $this->quantity);
        $changes = $details->differencesFrom($this->details);
        $this->details = $details;

        return $changes;
    }

    /**
     * Takes units out of force: one at least, never more than are in force, and every unit left
     * only when that was confirmed
     *
     * @throws MovementRefusedException
     */
    public function retire(int $units, bool $everyUnitConfirmed): void
    {
        $this->assertInForce();

        if ($units < 1 || $units > $this->quantity) {
            throw MovementRefusedException::because(MovementRefusal::UnitsOutOfRange);
        }

        if ($units === $this->quantity && ! $everyUnitConfirmed) {
            throw MovementRefusedException::because(MovementRefusal::EveryUnitUnconfirmed);
        }

        $this->quantity -= $units;
    }

    /**
     * Moves every unit to another location
     *
     * @throws MovementRefusedException
     */
    public function relocate(string $locationId): void
    {
        $this->assertInForce();

        if ($locationId === $this->locationId) {
            throw MovementRefusedException::because(MovementRefusal::SameLocation);
        }

        $this->locationId = $locationId;
    }

    /**
     * Puts a miscounted quantity right, up or down, and says by how much it changed. The units it
     * was acquired with stay as they were, and no unit left is a retirement, never an adjustment.
     *
     * @throws MovementRefusedException
     * @throws ItemValueTooHighException when that many units would be worth more than an amount holds
     */
    public function adjustCount(int $quantity): int
    {
        $this->assertInForce();

        if ($quantity < 1) {
            throw MovementRefusedException::because(MovementRefusal::CountToZero);
        }

        if ($quantity > self::MAX_UNITS) {
            throw MovementRefusedException::because(MovementRefusal::CountTooHigh);
        }

        if ($quantity === $this->quantity) {
            throw MovementRefusedException::because(MovementRefusal::CountUnchanged);
        }

        $this->assertFits($this->details, $quantity);
        $difference = $quantity - $this->quantity;
        $this->quantity = $quantity;

        return $difference;
    }

    /**
     * In force while any unit is
     */
    public function isInForce(): bool
    {
        return $this->quantity > 0;
    }

    /**
     * The units in force times the unit value; null while the item is not valued, never 0. It
     * always fits in an amount: the item never holds more.
     */
    public function totalValue(): ?Money
    {
        return $this->details->unitValue?->times($this->quantity);
    }

    /**
     * @throws ItemValueTooHighException
     */
    private function assertFits(ItemDetails $details, int $quantity): void
    {
        if ($details->unitValue instanceof Money && ! $details->unitValue->fitsTimes($quantity)) {
            throw ItemValueTooHighException::for($quantity, $details->unitValue);
        }
    }

    /**
     * An item with every unit retired is only kept for its history
     *
     * @throws MovementRefusedException
     */
    private function assertInForce(): void
    {
        if (! $this->isInForce()) {
            throw MovementRefusedException::because(MovementRefusal::NothingInForce);
        }
    }
}
