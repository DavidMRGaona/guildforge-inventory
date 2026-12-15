<?php

declare(strict_types=1);

namespace Modules\Inventory\Tests\Support;

use Modules\Inventory\Application\DTOs\ItemDetailsDTO;
use Modules\Inventory\Application\DTOs\NewItemDTO;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryCategoryModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryItemModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryLocationModel;

/**
 * Categories, locations and items for the tests, written straight to the tables
 */
trait CreatesInventoryItems
{
    protected function aCategory(string $name = 'Mobiliario', int $sort = 1): InventoryCategoryModel
    {
        return InventoryCategoryModel::query()->create(['name' => $name, 'sort' => $sort]);
    }

    protected function aLocation(string $name = 'Local', int $sort = 1): InventoryLocationModel
    {
        return InventoryLocationModel::query()->create(['name' => $name, 'sort' => $sort]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function anItem(array $attributes = []): InventoryItemModel
    {
        $quantity = $attributes['quantity'] ?? 4;

        return InventoryItemModel::query()->create([
            'name' => 'Sillas plegables',
            'category_id' => $attributes['category_id'] ?? InventoryCategoryModel::query()->value('id') ?? $this->aCategory()->id,
            'location_id' => $attributes['location_id'] ?? InventoryLocationModel::query()->value('id') ?? $this->aLocation()->id,
            'quantity' => $quantity,
            'initial_quantity' => max(1, is_int($quantity) ? $quantity : 1),
            'condition' => 'good',
            'acquisition_type' => 'purchase',
            ...$attributes,
        ]);
    }

    /**
     * What the form would send for an item, every optional field empty
     *
     * @param  array<string, string|null>  $overrides
     */
    protected function details(string $categoryId, array $overrides = []): ItemDetailsDTO
    {
        return new ItemDetailsDTO(
            name: $overrides['name'] ?? 'Sillas plegables',
            description: $overrides['description'] ?? null,
            categoryId: $categoryId,
            condition: $overrides['condition'] ?? 'good',
            acquisitionType: $overrides['acquisitionType'] ?? 'purchase',
            acquiredOn: $overrides['acquiredOn'] ?? null,
            unitValue: $overrides['unitValue'] ?? null,
            voucherReference: $overrides['voucherReference'] ?? null,
            bookValue: $overrides['bookValue'] ?? null,
            encumbrances: $overrides['encumbrances'] ?? null,
            notes: $overrides['notes'] ?? null,
            imagePublicId: $overrides['imagePublicId'] ?? null,
            barcode: $overrides['barcode'] ?? null,
        );
    }

    /**
     * @param  array<string, string|null>  $overrides
     */
    protected function newItem(string $categoryId, string $locationId, int $units = 4, array $overrides = []): NewItemDTO
    {
        return new NewItemDTO($this->details($categoryId, $overrides), $locationId, $units);
    }
}
