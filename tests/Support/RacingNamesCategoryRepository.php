<?php

declare(strict_types=1);

namespace Modules\Inventory\Tests\Support;

use Modules\Inventory\Domain\Entities\Category;
use Modules\Inventory\Domain\Repositories\CategoryRepositoryInterface;
use Modules\Inventory\Domain\ValueObjects\CatalogueName;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Repositories\EloquentCategoryRepository;

/**
 * Two people saving the same name at once: both checks find it free, and only the database's
 * unique index stops the second save.
 */
final readonly class RacingNamesCategoryRepository implements CategoryRepositoryInterface
{
    private EloquentCategoryRepository $stored;

    public function __construct()
    {
        $this->stored = new EloquentCategoryRepository;
    }

    public function find(string $id): ?Category
    {
        return $this->stored->find($id);
    }

    public function save(Category $category): void
    {
        $this->stored->save($category);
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
