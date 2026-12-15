<?php

declare(strict_types=1);

namespace Modules\Inventory\Infrastructure\Persistence\Eloquent\Queries;

use DateTimeImmutable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Modules\Inventory\Application\DTOs\InventoryAtDateDTO;
use Modules\Inventory\Domain\Enums\MovementType;
use Modules\Inventory\Domain\ValueObjects\ClosedItem;
use Modules\Inventory\Domain\ValueObjects\Money;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryItemModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryMovementModel;

/**
 * The inventory as it stood at the end of a day, worked out from the items now and the movements
 * dated after that day:
 *
 * - An item is there when it was acquired by then; an unknown acquisition date is earlier than
 *   any. Its acquisition or import movement never decides it: its day may have been corrected
 *   since, and an item of unknown date is acquired on the day it was added.
 * - Its units then are those in force now minus what the retirements and count adjustments dated
 *   after the day changed; with none left then, it is not there.
 * - Its location then is the one the first relocation after the day took it from, or the
 *   current one.
 * - Everything else is as the item is now.
 *
 * Days are compared as calendar days (whereDate), whatever time the column was written with.
 */
final readonly class InventoryAtDateQuery
{
    /** Movements that change what a closing copies of an item */
    private const array QUANTITY_TYPES = [MovementType::Retired, MovementType::CountAdjusted];

    /**
     * @param  bool  $lock  locks the rows of the items read until the surrounding transaction
     *                      ends, so no movement is written and no item deleted meanwhile
     */
    public function at(DateTimeImmutable $day, bool $lock = false): InventoryAtDateDTO
    {
        $date = $day->format('Y-m-d');

        $query = InventoryItemModel::query()
            ->with(['category', 'location'])
            ->where(static fn (Builder $query): Builder => $query
                ->whereNull('acquired_on')
                ->orWhereDate('acquired_on', '<=', $date))
            ->orderBy('name')
            ->orderBy('id');

        if ($lock) {
            $query->lockForUpdate();
        }

        $items = $query->get();
        $later = $this->laterMovements($date);

        $closed = [];
        $changedLater = [];

        foreach ($items as $item) {
            $movements = $later->get($item->id, new Collection);

            if ($movements->isNotEmpty()) {
                $changedLater[] = $item->name;
            }

            $quantity = $item->quantity - (int) $movements
                ->filter(static fn (InventoryMovementModel $movement): bool => in_array(MovementType::tryFrom($movement->type), self::QUANTITY_TYPES, true))
                ->sum(static fn (InventoryMovementModel $movement): int => $movement->quantity_delta ?? 0);

            if ($quantity <= 0) {
                continue;
            }

            $firstRelocation = $movements->first(static fn (InventoryMovementModel $movement): bool => $movement->type === MovementType::Relocated->value);

            $closed[] = new ClosedItem(
                itemId: $item->id,
                name: $item->name,
                description: $item->description,
                categoryName: (string) $item->category?->name,
                locationName: $firstRelocation->from_location_name ?? (string) $item->location?->name,
                quantity: $quantity,
                condition: $item->condition,
                acquisitionType: $item->acquisition_type,
                acquiredOn: $item->acquired_on instanceof DateTimeInterface ? new DateTimeImmutable($item->acquired_on->format('Y-m-d')) : null,
                unitValue: $item->unit_value !== null ? Money::fromDecimal($item->unit_value) : null,
                voucherReference: $item->voucher_reference,
                bookValue: $item->book_value !== null ? Money::fromDecimal($item->book_value) : null,
                encumbrances: $item->encumbrances,
            );
        }

        /** @var list<string> $acquiredLater */
        $acquiredLater = InventoryItemModel::query()
            ->whereDate('acquired_on', '>', $date)
            ->orderBy('name')
            ->pluck('name')
            ->all();

        return new InventoryAtDateDTO($closed, $changedLater, $acquiredLater);
    }

    /**
     * The movements dated after the day that change units or location, by item, in the order
     * they happened. Those of every item: few are dated after a closing day, and items acquired
     * later are only left out when read
     *
     * @return Collection<string, Collection<int, InventoryMovementModel>>
     */
    private function laterMovements(string $date): Collection
    {
        $types = array_map(
            static fn (MovementType $type): string => $type->value,
            [...self::QUANTITY_TYPES, MovementType::Relocated],
        );

        /** @var Collection<string, Collection<int, InventoryMovementModel>> */
        return InventoryMovementModel::query()
            ->whereIn('type', $types)
            ->whereDate('occurred_on', '>', $date)
            ->orderBy('occurred_on')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get()
            ->groupBy('item_id');
    }
}
