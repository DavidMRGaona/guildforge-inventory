<?php

declare(strict_types=1);

namespace Modules\Inventory\Infrastructure\Persistence\Eloquent\Repositories;

use DateTimeImmutable;
use DateTimeInterface;
use Modules\Inventory\Domain\Entities\InventoryItem;
use Modules\Inventory\Domain\Enums\AcquisitionType;
use Modules\Inventory\Domain\Enums\ItemCondition;
use Modules\Inventory\Domain\Repositories\ItemRepositoryInterface;
use Modules\Inventory\Domain\ValueObjects\ItemDetails;
use Modules\Inventory\Domain\ValueObjects\Money;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryItemModel;

final readonly class EloquentItemRepository implements ItemRepositoryInterface
{
    public function find(string $id): ?InventoryItem
    {
        $model = InventoryItemModel::query()->find($id);

        return $model instanceof InventoryItemModel ? $this->toEntity($model) : null;
    }

    public function findForUpdate(string $id): ?InventoryItem
    {
        $model = InventoryItemModel::query()->lockForUpdate()->find($id);

        return $model instanceof InventoryItemModel ? $this->toEntity($model) : null;
    }

    public function save(InventoryItem $item): void
    {
        // The id is the entity's: it is not fillable, so it is set apart
        $model = InventoryItemModel::query()->find($item->id) ?? (new InventoryItemModel)->forceFill(['id' => $item->id]);

        $model->fill([
            ...$item->details->toArray(),
            'location_id' => $item->locationId,
            'quantity' => $item->quantity,
            'initial_quantity' => $item->initialQuantity,
            'created_by' => $item->createdBy,
        ]);
        $model->save();
    }

    public function delete(string $id): void
    {
        // The movements go with it (cascade)
        InventoryItemModel::query()->whereKey($id)->delete();
    }

    public function anyInCategory(string $categoryId): bool
    {
        return InventoryItemModel::query()->where('category_id', $categoryId)->exists();
    }

    public function anyInLocation(string $locationId): bool
    {
        return InventoryItemModel::query()->where('location_id', $locationId)->exists();
    }

    private function toEntity(InventoryItemModel $model): InventoryItem
    {
        $details = new ItemDetails(
            name: $model->name,
            description: $model->description,
            categoryId: $model->category_id,
            condition: ItemCondition::from($model->condition),
            acquisitionType: AcquisitionType::from($model->acquisition_type),
            acquiredOn: $model->acquired_on instanceof DateTimeInterface
                ? new DateTimeImmutable($model->acquired_on->format('Y-m-d'))
                : null,
            unitValue: $model->unit_value !== null ? Money::fromDecimal($model->unit_value) : null,
            voucherReference: $model->voucher_reference,
            bookValue: $model->book_value !== null ? Money::fromDecimal($model->book_value) : null,
            encumbrances: $model->encumbrances,
            notes: $model->notes,
            imagePublicId: $model->image_public_id,
        );

        return InventoryItem::restore(
            id: $model->id,
            details: $details,
            locationId: $model->location_id,
            quantity: $model->quantity,
            initialQuantity: $model->initial_quantity,
            createdBy: $model->created_by,
        );
    }
}
