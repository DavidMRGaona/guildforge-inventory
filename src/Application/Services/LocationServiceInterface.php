<?php

declare(strict_types=1);

namespace Modules\Inventory\Application\Services;

use InvalidArgumentException;
use Modules\Inventory\Application\DTOs\LocationDataDTO;
use Modules\Inventory\Domain\Entities\Location;
use Modules\Inventory\Domain\Exceptions\CatalogueEntryInUseException;
use Modules\Inventory\Domain\Exceptions\CatalogueEntryNotFoundException;
use Modules\Inventory\Domain\Exceptions\CatalogueNameTakenException;

/**
 * The one way locations are created, edited and deleted, from the panel or anywhere else
 */
interface LocationServiceInterface
{
    /**
     * A new location goes last in the list
     *
     * @throws CatalogueNameTakenException
     * @throws InvalidArgumentException when the name is blank or too long, or the description too long
     */
    public function create(LocationDataDTO $data): Location;

    /**
     * @throws CatalogueEntryNotFoundException
     * @throws CatalogueNameTakenException
     * @throws InvalidArgumentException when the name is blank or too long, or the description too long
     */
    public function update(string $id, LocationDataDTO $data): Location;

    /**
     * Refused while any item, retired ones included, uses it
     *
     * @throws CatalogueEntryNotFoundException
     * @throws CatalogueEntryInUseException
     */
    public function delete(string $id): void;

    /**
     * Whether any item, retired ones included, uses the location: it cannot be deleted then
     */
    public function isInUse(string $id): bool;

    /**
     * Whether a location other than $exceptId already has this name, ignoring capitals and
     * surrounding spaces. A blank or too long name is never taken: the form refuses it apart.
     */
    public function isNameTaken(string $name, ?string $exceptId = null): bool;
}
