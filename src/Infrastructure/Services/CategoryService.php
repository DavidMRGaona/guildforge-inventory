<?php

declare(strict_types=1);

namespace Modules\Inventory\Infrastructure\Services;

use Illuminate\Support\Str;
use InvalidArgumentException;
use Modules\Inventory\Application\DTOs\CategoryDataDTO;
use Modules\Inventory\Application\Services\CategoryServiceInterface;
use Modules\Inventory\Domain\Entities\Category;
use Modules\Inventory\Domain\Exceptions\CatalogueEntryInUseException;
use Modules\Inventory\Domain\Exceptions\CatalogueEntryNotFoundException;
use Modules\Inventory\Domain\Exceptions\CatalogueNameTakenException;
use Modules\Inventory\Domain\Repositories\CategoryRepositoryInterface;
use Modules\Inventory\Domain\Repositories\ItemRepositoryInterface;
use Modules\Inventory\Domain\ValueObjects\CatalogueName;

final readonly class CategoryService implements CategoryServiceInterface
{
    public function __construct(
        private CategoryRepositoryInterface $categories,
        private ItemRepositoryInterface $items,
    ) {}

    public function create(CategoryDataDTO $data): Category
    {
        $name = $this->availableName($data->name, null);
        $category = new Category(Str::uuid7()->toString(), $name, $this->categories->nextSort());
        $this->categories->save($category);

        return $category;
    }

    public function update(string $id, CategoryDataDTO $data): Category
    {
        $category = $this->find($id);
        $category->rename($this->availableName($data->name, $id));
        $this->categories->save($category);

        return $category;
    }

    public function delete(string $id): void
    {
        $this->find($id);

        // Retired items count too: their history still names it
        if ($this->isInUse($id)) {
            throw CatalogueEntryInUseException::withId($id);
        }

        $this->categories->delete($id);
    }

    public function isInUse(string $id): bool
    {
        return $this->items->anyInCategory($id);
    }

    public function isNameTaken(string $name, ?string $exceptId = null): bool
    {
        try {
            return $this->categories->nameTaken(CatalogueName::fromString($name), $exceptId);
        } catch (InvalidArgumentException) {
            return false;
        }
    }

    private function find(string $id): Category
    {
        return $this->categories->find($id) ?? throw CatalogueEntryNotFoundException::withId($id);
    }

    private function availableName(string $typed, ?string $exceptId): CatalogueName
    {
        $name = CatalogueName::fromString($typed);

        if ($this->categories->nameTaken($name, $exceptId)) {
            throw CatalogueNameTakenException::forName($name->value);
        }

        return $name;
    }
}
