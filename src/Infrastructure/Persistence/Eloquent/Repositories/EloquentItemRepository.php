<?php

declare(strict_types=1);

namespace Modules\Inventory\Infrastructure\Persistence\Eloquent\Repositories;

use DateTimeImmutable;
use DateTimeInterface;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Modules\Inventory\Domain\Entities\InventoryItem;
use Modules\Inventory\Domain\Enums\AcquisitionType;
use Modules\Inventory\Domain\Enums\ItemCondition;
use Modules\Inventory\Domain\Exceptions\CatalogueEntryNotFoundException;
use Modules\Inventory\Domain\Repositories\ItemRepositoryInterface;
use Modules\Inventory\Domain\ValueObjects\Barcode;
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

    public function findLatestWithBarcode(string $barcode, ?string $exceptId = null): ?InventoryItem
    {
        $model = InventoryItemModel::query()
            ->where('barcode', $barcode)
            ->when($exceptId !== null, static fn ($query) => $query->whereKeyNot($exceptId))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->first();

        return $model instanceof InventoryItemModel ? $this->toEntity($model) : null;
    }

    public function anyWithPhoto(string $imagePublicId): bool
    {
        return InventoryItemModel::query()->where('image_public_id', $imagePublicId)->exists();
    }

    /**
     * The service checks first that the category and location exist; one deleted right after is
     * stopped here by the foreign key and reported the same way, never as a database error
     *
     * @throws CatalogueEntryNotFoundException
     */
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

        try {
            // In a savepoint, so the refused write never aborts a surrounding transaction (PostgreSQL)
            DB::transaction(static fn (): bool => $model->save());
        } catch (QueryException $e) {
            if (! $this->isForeignKeyViolation($e)) {
                throw $e;
            }

            throw CatalogueEntryNotFoundException::goneWhileSaving();
        }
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

    /**
     * PostgreSQL names it (23503); SQLite answers every constraint with 23000 and says which in
     * the message
     */
    private function isForeignKeyViolation(QueryException $e): bool
    {
        return (string) $e->getCode() === '23503' || str_contains($e->getMessage(), 'FOREIGN KEY constraint failed');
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
            // Stored normalised; a value written by other means is read as none rather than failing
            barcode: $model->barcode === null ? null : Barcode::tryFrom($model->barcode),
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
