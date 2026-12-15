<?php

declare(strict_types=1);

namespace Modules\Inventory\Tests\Support;

use Illuminate\Database\Query\Builder;
use Modules\Inventory\Domain\Entities\Location;
use Modules\Inventory\Domain\Repositories\LocationRepositoryInterface;
use Modules\Inventory\Domain\ValueObjects\CatalogueName;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryLocationModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Repositories\EloquentLocationRepository;

/**
 * Someone deletes the location right after the item service found it: find() answers it and the
 * row is gone by the time the item is written
 */
final readonly class VanishingLocationRepository implements LocationRepositoryInterface
{
    private EloquentLocationRepository $inner;

    public function __construct()
    {
        $this->inner = new EloquentLocationRepository;
    }

    public function find(string $id): ?Location
    {
        $found = $this->inner->find($id);
        // Only as the database allows it: one no item is kept in
        InventoryLocationModel::query()
            ->whereKey($id)
            ->whereNotExists(static fn (Builder $items): Builder => $items->from('inventory_items')->whereColumn('inventory_items.location_id', 'inventory_locations.id'))
            ->delete();

        return $found;
    }

    public function save(Location $location): void
    {
        $this->inner->save($location);
    }

    public function delete(string $id): void
    {
        $this->inner->delete($id);
    }

    public function nameTaken(CatalogueName $name, ?string $exceptId = null): bool
    {
        return $this->inner->nameTaken($name, $exceptId);
    }

    public function nextSort(): int
    {
        return $this->inner->nextSort();
    }
}
