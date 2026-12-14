<?php

declare(strict_types=1);

namespace Modules\Inventory\Infrastructure\Persistence\Eloquent\Repositories;

use Modules\Inventory\Domain\Entities\Category;
use Modules\Inventory\Domain\Repositories\CategoryRepositoryInterface;
use Modules\Inventory\Domain\ValueObjects\CatalogueName;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryCategoryModel;

final readonly class EloquentCategoryRepository implements CategoryRepositoryInterface
{
    public function find(string $id): ?Category
    {
        $model = InventoryCategoryModel::query()->find($id);

        if (! $model instanceof InventoryCategoryModel) {
            return null;
        }

        return new Category(
            id: $model->id,
            name: CatalogueName::fromString($model->name),
            sort: $model->sort,
        );
    }

    public function save(Category $category): void
    {
        // The id is the entity's, not one HasUuids would make up: it is not fillable, so it is set apart
        $model = InventoryCategoryModel::query()->find($category->id) ?? (new InventoryCategoryModel)->forceFill(['id' => $category->id]);
        $model->fill(['name' => $category->name->value, 'sort' => $category->sort])->save();
    }

    public function delete(string $id): void
    {
        InventoryCategoryModel::query()->whereKey($id)->delete();
    }

    /**
     * Compared in PHP: lower() in SQLite only folds ASCII, and the list is short
     */
    public function nameTaken(CatalogueName $name, ?string $exceptId = null): bool
    {
        return InventoryCategoryModel::query()
            ->when($exceptId !== null, static fn ($query) => $query->whereKeyNot($exceptId))
            ->pluck('name')
            ->contains(static fn (string $other): bool => mb_strtolower(CatalogueName::normalise($other)) === $name->comparisonKey());
    }

    public function nextSort(): int
    {
        $last = InventoryCategoryModel::query()->max('sort');

        return (is_numeric($last) ? (int) $last : 0) + 1;
    }
}
