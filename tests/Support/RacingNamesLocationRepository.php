<?php

declare(strict_types=1);

namespace Modules\Inventory\Tests\Support;

use Modules\Inventory\Domain\Entities\Location;
use Modules\Inventory\Domain\Repositories\LocationRepositoryInterface;
use Modules\Inventory\Domain\ValueObjects\CatalogueName;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Repositories\EloquentLocationRepository;

/**
 * Two people saving the same name at once: both checks find it free, and only the database's
 * unique index stops the second save.
 */
final readonly class RacingNamesLocationRepository implements LocationRepositoryInterface
{
    private EloquentLocationRepository $stored;

    public function __construct()
    {
        $this->stored = new EloquentLocationRepository;
    }

    public function find(string $id): ?Location
    {
        return $this->stored->find($id);
    }

    public function save(Location $location): void
    {
        $this->stored->save($location);
    }

    public function delete(string $id): void
    {
        $this->stored->delete($id);
    }

    public function nameTaken(CatalogueName $name, ?string $exceptId = null): bool
    {
        return false;
    }

    public function nextSort(): int
    {
        return $this->stored->nextSort();
    }
}
