<?php

declare(strict_types=1);

namespace Modules\Inventory\Infrastructure\Persistence\Eloquent\Repositories;

use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Modules\Inventory\Domain\Entities\Category;
use Modules\Inventory\Domain\Exceptions\CatalogueEntryInUseException;
use Modules\Inventory\Domain\Exceptions\CatalogueNameTakenException;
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

    /**
     * The service checks the name first, ignoring capitals. Someone saving the very same name
     * meanwhile is stopped by the unique index and reported as a taken name; two names that
     * differ only in capitals saved at the same moment both get in, an accepted limit.
     *
     * @throws CatalogueNameTakenException
     */
    public function save(Category $category): void
    {
        // The id is the entity's, not one HasUuids would make up: it is not fillable, so it is set apart
        $model = InventoryCategoryModel::query()->find($category->id) ?? (new InventoryCategoryModel)->forceFill(['id' => $category->id]);
        $model->fill(['name' => $category->name->value, 'sort' => $category->sort]);

        try {
            // In a savepoint, so the refused insert never aborts a surrounding transaction (PostgreSQL)
            DB::transaction(static fn (): bool => $model->save());
        } catch (UniqueConstraintViolationException) {
            throw CatalogueNameTakenException::forName($category->name->value);
        }
    }

    /**
     * The service checks first that no item uses it; an item added meanwhile is stopped by the
     * foreign key and reported the same way
     *
     * @throws CatalogueEntryInUseException
     */
    public function delete(string $id): void
    {
        try {
            // In a savepoint, so the refused delete never aborts a surrounding transaction (PostgreSQL)
            DB::transaction(static fn (): mixed => InventoryCategoryModel::query()->whereKey($id)->delete());
        } catch (QueryException $e) {
            if (! str_starts_with((string) $e->getCode(), '23')) {
                throw $e;
            }

            throw CatalogueEntryInUseException::withId($id);
        }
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
