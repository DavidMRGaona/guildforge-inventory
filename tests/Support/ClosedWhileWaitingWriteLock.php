<?php

declare(strict_types=1);

namespace Modules\Inventory\Tests\Support;

use Modules\Inventory\Infrastructure\Persistence\Eloquent\InventoryWriteLock;

/**
 * Someone closes the inventory while an item added by hand or an import waits for the lock: the
 * closing is there by the time the lock is granted, after the date was first checked
 */
final readonly class ClosedWhileWaitingWriteLock extends InventoryWriteLock
{
    public function __construct(private string $closedOn) {}

    public function forNewItem(string $categoryId): void
    {
        ClosedWhileWaiting::close($this->closedOn);
        parent::forNewItem($categoryId);
    }

    public function forImport(): void
    {
        ClosedWhileWaiting::close($this->closedOn);
        parent::forImport();
    }
}
