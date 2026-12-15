<?php

declare(strict_types=1);

namespace Modules\Inventory\Domain\Repositories;

use Modules\Inventory\Domain\Entities\Location;
use Modules\Inventory\Domain\Exceptions\CatalogueEntryInUseException;
use Modules\Inventory\Domain\ValueObjects\CatalogueName;

interface LocationRepositoryInterface
{
    public function find(string $id): ?Location;

    /**
     * Create or update
     */
    public function save(Location $location): void;

    /**
     * @throws CatalogueEntryInUseException when an item uses it
     */
    public function delete(string $id): void;

    /**
     * Whether another location has the same name, ignoring capitals
     */
    public function nameTaken(CatalogueName $name, ?string $exceptId = null): bool;

    /**
     * The position after the last location
     */
    public function nextSort(): int;
}
