<?php

declare(strict_types=1);

namespace Modules\Inventory\Tests\Support;

use Modules\Inventory\Domain\Entities\InventoryItem;
use Modules\Inventory\Domain\Repositories\ItemRepositoryInterface;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Repositories\EloquentItemRepository;

/**
 * Someone closes the inventory while the item service waits for the item's lock: the closing is
 * there by the time the lock is granted, after the date was first checked
 */
final readonly class ClosedWhileWaitingItemRepository implements ItemRepositoryInterface
{
    private EloquentItemRepository $inner;

    public function __construct(private string $closedOn)
    {
        $this->inner = new EloquentItemRepository;
    }

    public function find(string $id): ?InventoryItem
    {
        return $this->inner->find($id);
    }

    public function findForUpdate(string $id): ?InventoryItem
    {
        ClosedWhileWaiting::close($this->closedOn);

        return $this->inner->findForUpdate($id);
    }

    public function save(InventoryItem $item): void
    {
        $this->inner->save($item);
    }

    public function delete(string $id): void
    {
        $this->inner->delete($id);
    }

    public function anyInCategory(string $categoryId): bool
    {
        return $this->inner->anyInCategory($categoryId);
    }

    public function anyInLocation(string $locationId): bool
    {
        return $this->inner->anyInLocation($locationId);
    }
}
