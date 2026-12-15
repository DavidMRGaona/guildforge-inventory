<?php

declare(strict_types=1);

namespace Modules\Inventory\Domain\Repositories;

use Modules\Inventory\Domain\Entities\InventoryItem;
use Modules\Inventory\Domain\Exceptions\CatalogueEntryNotFoundException;

interface ItemRepositoryInterface
{
    public function find(string $id): ?InventoryItem;

    /**
     * The item, its row locked until the surrounding transaction ends
     */
    public function findForUpdate(string $id): ?InventoryItem;

    /**
     * The item last added with this barcode (kept as Barcode normalises it), retired ones
     * included, leaving out the one given
     */
    public function findLatestWithBarcode(string $barcode, ?string $exceptId = null): ?InventoryItem;

    /**
     * Whether any item, retired ones included, has this photo
     */
    public function anyWithPhoto(string $imagePublicId): bool;

    /**
     * Create or update
     *
     * @throws CatalogueEntryNotFoundException when its category or location no longer exists
     */
    public function save(InventoryItem $item): void;

    /**
     * Deletes the item and, with it, its movements
     */
    public function delete(string $id): void;

    /**
     * Whether any item, retired ones included, is filed under the category
     */
    public function anyInCategory(string $categoryId): bool;

    /**
     * Whether any item, retired ones included, is kept in the location
     */
    public function anyInLocation(string $locationId): bool;
}
