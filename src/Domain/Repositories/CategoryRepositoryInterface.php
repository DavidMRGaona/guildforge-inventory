<?php

declare(strict_types=1);

namespace Modules\Inventory\Domain\Repositories;

use Modules\Inventory\Domain\Entities\Category;
use Modules\Inventory\Domain\Exceptions\CatalogueEntryInUseException;
use Modules\Inventory\Domain\ValueObjects\CatalogueName;

interface CategoryRepositoryInterface
{
    public function find(string $id): ?Category;

    /**
     * Create or update
     */
    public function save(Category $category): void;

    /**
     * @throws CatalogueEntryInUseException when an item uses it
     */
    public function delete(string $id): void;

    /**
     * Whether another category has the same name, ignoring capitals
     */
    public function nameTaken(CatalogueName $name, ?string $exceptId = null): bool;

    /**
     * The position after the last category
     */
    public function nextSort(): int;
}
