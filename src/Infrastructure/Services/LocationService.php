<?php

declare(strict_types=1);

namespace Modules\Inventory\Infrastructure\Services;

use Illuminate\Support\Str;
use InvalidArgumentException;
use Modules\Inventory\Application\DTOs\LocationDataDTO;
use Modules\Inventory\Application\Services\LocationServiceInterface;
use Modules\Inventory\Domain\Entities\Location;
use Modules\Inventory\Domain\Exceptions\CatalogueEntryNotFoundException;
use Modules\Inventory\Domain\Exceptions\CatalogueNameTakenException;
use Modules\Inventory\Domain\Repositories\LocationRepositoryInterface;
use Modules\Inventory\Domain\ValueObjects\CatalogueName;

final readonly class LocationService implements LocationServiceInterface
{
    public function __construct(
        private LocationRepositoryInterface $locations,
    ) {}

    public function create(LocationDataDTO $data): Location
    {
        $name = $this->availableName($data->name, null);
        $location = new Location(Str::uuid7()->toString(), $name, $data->description, $this->locations->nextSort());
        $this->locations->save($location);

        return $location;
    }

    public function update(string $id, LocationDataDTO $data): Location
    {
        $location = $this->find($id);
        $location->rename($this->availableName($data->name, $id));
        $location->describe($data->description);
        $this->locations->save($location);

        return $location;
    }

    public function delete(string $id): void
    {
        $this->find($id);
        $this->locations->delete($id);
    }

    public function isNameTaken(string $name, ?string $exceptId = null): bool
    {
        try {
            return $this->locations->nameTaken(CatalogueName::fromString($name), $exceptId);
        } catch (InvalidArgumentException) {
            return false;
        }
    }

    private function find(string $id): Location
    {
        return $this->locations->find($id) ?? throw CatalogueEntryNotFoundException::withId($id);
    }

    private function availableName(string $typed, ?string $exceptId): CatalogueName
    {
        $name = CatalogueName::fromString($typed);

        if ($this->locations->nameTaken($name, $exceptId)) {
            throw CatalogueNameTakenException::forName($name->value);
        }

        return $name;
    }
}
