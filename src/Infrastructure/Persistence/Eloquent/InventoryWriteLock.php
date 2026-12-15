<?php

declare(strict_types=1);

namespace Modules\Inventory\Infrastructure\Persistence\Eloquent;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * What keeps the closing rule of the dates true while two people write at once: one row of
 * `inventory_locks`, which exists whatever the inventory holds. A closing locks it for itself
 * until it is stored; a movement, an item added by hand, an import and a deletion share it and
 * check their date (or whether the item was copied) again once they hold it. Whichever comes
 * second waits, and then either sees the new closing (and is refused) or is seen by it (and
 * copied). Writes share it, so they never wait for each other.
 *
 * Taken first in a transaction, before any other row. Only PostgreSQL takes these locks; SQLite
 * writes one transaction at a time anyway. Not final: the tests stand in for it to close the
 * inventory while a write waits.
 */
readonly class InventoryWriteLock
{
    private const string TABLE = 'inventory_locks';

    private const string CLOSINGS = 'closings';

    /**
     * Until the surrounding transaction ends: no movement, new item, import or deletion meanwhile
     */
    public function forClosing(): void
    {
        $this->row()->lockForUpdate()->value('name');
    }

    /**
     * Until the surrounding transaction ends: no closing is made meanwhile. Other writes go on.
     */
    public function forWriting(): void
    {
        $this->row()->sharedLock()->value('name');
    }

    /**
     * The row, created by whoever needs it first: a second one written at once waits for the
     * first and is left out. In a savepoint, so nothing about creating it can abort the
     * surrounding transaction (PostgreSQL)
     */
    private function row(): Builder
    {
        DB::transaction(static fn (): int => DB::table(self::TABLE)->insertOrIgnore(['name' => self::CLOSINGS]));

        return DB::table(self::TABLE)->where('name', self::CLOSINGS);
    }
}
