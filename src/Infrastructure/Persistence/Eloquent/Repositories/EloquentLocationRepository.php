<?php

declare(strict_types=1);

namespace Modules\Inventory\Infrastructure\Persistence\Eloquent\Repositories;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Modules\Inventory\Domain\Entities\Location;
use Modules\Inventory\Domain\Exceptions\CatalogueNameTakenException;
use Modules\Inventory\Domain\Repositories\LocationRepositoryInterface;
use Modules\Inventory\Domain\ValueObjects\CatalogueName;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryLocationModel;

final readonly class EloquentLocationRepository implements LocationRepositoryInterface
{
    public function find(string $id): ?Location
    {
        $model = InventoryLocationModel::query()->find($id);

        if (! $model instanceof InventoryLocationModel) {
            return null;
        }

        return new Location(
            id: $model->id,
            name: CatalogueName::fromString($model->name),
            description: $model->description,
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
    public function save(Location $location): void
    {
        // The id is the entity's, not one HasUuids would make up: it is not fillable, so it is set apart
        $model = InventoryLocationModel::query()->find($location->id) ?? (new InventoryLocationModel)->forceFill(['id' => $location->id]);
        $model->fill(['name' => $location->name->value, 'description' => $location->description, 'sort' => $location->sort]);

        try {
            // In a savepoint, so the refused insert never aborts a surrounding transaction (PostgreSQL)
            DB::transaction(static fn (): bool => $model->save());
        } catch (UniqueConstraintViolationException) {
            throw CatalogueNameTakenException::forName($location->name->value);
        }
    }

    public function delete(string $id): void
    {
        InventoryLocationModel::query()->whereKey($id)->delete();
    }

    /**
     * Compared in PHP: lower() in SQLite only folds ASCII, and the list is short
     */
    public function nameTaken(CatalogueName $name, ?string $exceptId = null): bool
    {
        return InventoryLocationModel::query()
            ->when($exceptId !== null, static fn ($query) => $query->whereKeyNot($exceptId))
            ->pluck('name')
            ->contains(static fn (string $other): bool => mb_strtolower(CatalogueName::normalise($other)) === $name->comparisonKey());
    }

    public function nextSort(): int
    {
        $last = InventoryLocationModel::query()->max('sort');

        return (is_numeric($last) ? (int) $last : 0) + 1;
    }
}
