<?php

declare(strict_types=1);

namespace Modules\Inventory\Infrastructure\Persistence\Eloquent;

use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryCategoryModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryItemModel;

/**
 * What keeps the closing rule of the dates true while two people write at once. A closing locks
 * every item and then every category until it is stored; a movement checks its date again with
 * its item locked, and an item added by hand checks its acquisition date again with its category
 * locked for sharing. Whichever comes second waits, and then either sees the new closing (and is
 * refused) or is seen by it (and copied). Items first, categories after: a correction of an item
 * holds the item and then touches its new category, so the other order could deadlock.
 *
 * Only PostgreSQL takes these locks; SQLite writes one transaction at a time anyway.
 */
final readonly class InventoryWriteLock
{
    /**
     * Until the surrounding transaction ends: no movement is written, no item deleted and no
     * item added meanwhile
     */
    public function forClosing(): void
    {
        InventoryItemModel::query()->orderBy('id')->lockForUpdate()->pluck('id');
        InventoryCategoryModel::query()->orderBy('id')->lockForUpdate()->pluck('id');
    }

    /**
     * Until the surrounding transaction ends: no closing is made meanwhile. Adding items under
     * other categories, or under this one, still goes on at once.
     */
    public function forNewItem(string $categoryId): void
    {
        InventoryCategoryModel::query()->whereKey($categoryId)->sharedLock()->pluck('id');
    }
}
