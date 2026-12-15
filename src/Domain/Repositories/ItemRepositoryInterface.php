<?php

declare(strict_types=1);

namespace Modules\Inventory\Domain\Repositories;

use Modules\Inventory\Domain\Entities\InventoryItem;

interface ItemRepositoryInterface
{
    public function find(string $id): ?InventoryItem;

    /**
     * The item, its row locked until the surrounding transaction ends
     */
    public function findForUpdate(string $id): ?InventoryItem;

    /**
     * Create or update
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
