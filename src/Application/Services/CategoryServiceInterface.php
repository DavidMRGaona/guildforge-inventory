<?php

declare(strict_types=1);

namespace Modules\Inventory\Application\Services;

use InvalidArgumentException;
use Modules\Inventory\Application\DTOs\CategoryDataDTO;
use Modules\Inventory\Domain\Entities\Category;
use Modules\Inventory\Domain\Exceptions\CatalogueEntryInUseException;
use Modules\Inventory\Domain\Exceptions\CatalogueEntryNotFoundException;
use Modules\Inventory\Domain\Exceptions\CatalogueNameTakenException;

/**
 * The one way categories are created, renamed and deleted, from the panel or anywhere else
 */
interface CategoryServiceInterface
{
    /**
     * A new category goes last in the list
     *
     * @throws CatalogueNameTakenException
     * @throws InvalidArgumentException when the name is blank or too long
     */
    public function create(CategoryDataDTO $data): Category;

    /**
     * @throws CatalogueEntryNotFoundException
     * @throws CatalogueNameTakenException
     * @throws InvalidArgumentException when the name is blank or too long
     */
    public function update(string $id, CategoryDataDTO $data): Category;

    /**
     * Refused while any item, retired ones included, uses it
     *
     * @throws CatalogueEntryNotFoundException
     * @throws CatalogueEntryInUseException
     */
    public function delete(string $id): void;

    /**
     * Whether any item, retired ones included, uses the category: it cannot be deleted then
     */
    public function isInUse(string $id): bool;

    /**
     * Whether a category other than $exceptId already has this name, ignoring capitals and
     * surrounding spaces. A blank or too long name is never taken: the form refuses it apart.
     */
    public function isNameTaken(string $name, ?string $exceptId = null): bool;
}
