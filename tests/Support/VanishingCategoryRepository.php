<?php

declare(strict_types=1);

namespace Modules\Inventory\Tests\Support;

use Illuminate\Database\Query\Builder;
use Modules\Inventory\Domain\Entities\Category;
use Modules\Inventory\Domain\Repositories\CategoryRepositoryInterface;
use Modules\Inventory\Domain\ValueObjects\CatalogueName;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryCategoryModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Repositories\EloquentCategoryRepository;

/**
 * Someone deletes the category right after the item service found it: find() answers it and the
 * row is gone by the time the item is written
 */
final readonly class VanishingCategoryRepository implements CategoryRepositoryInterface
{
    private EloquentCategoryRepository $inner;

    public function __construct()
    {
        $this->inner = new EloquentCategoryRepository;
    }

    public function find(string $id): ?Category
    {
        $found = $this->inner->find($id);
        // Only as the database allows it: one no item is filed under
        InventoryCategoryModel::query()
            ->whereKey($id)
            ->whereNotExists(static fn (Builder $items): Builder => $items->from('inventory_items')->whereColumn('inventory_items.category_id', 'inventory_categories.id'))
            ->delete();

        return $found;
    }

    public function save(Category $category): void
    {
        $this->inner->save($category);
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
