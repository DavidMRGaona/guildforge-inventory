<?php

declare(strict_types=1);

namespace Modules\Inventory\Application\Services;

use InvalidArgumentException;
use Modules\Inventory\Application\DTOs\ItemDetailsDTO;
use Modules\Inventory\Application\DTOs\NewItemDTO;
use Modules\Inventory\Domain\Entities\InventoryItem;
use Modules\Inventory\Domain\Exceptions\AcquisitionDateRefusedException;
use Modules\Inventory\Domain\Exceptions\CatalogueEntryNotFoundException;
use Modules\Inventory\Domain\Exceptions\ItemNotFoundException;

/**
 * The one way items are added, corrected and deleted. Each change and the movement that records
 * it are written in one transaction, and a photo the item lets go of is released through the
 * core once that transaction commits.
 */
interface ItemServiceInterface
{
    /**
     * Adds the item with every unit in force and records its acquisition, dated on the acquisition
     * date or, when unknown, on today in the display zone
     *
     * @throws AcquisitionDateRefusedException
     * @throws CatalogueEntryNotFoundException when the category or the location does not exist
     * @throws InvalidArgumentException when a value is malformed or out of range
     */
    public function create(NewItemDTO $data, ?string $actorId): InventoryItem;

    /**
     * Corrects the details and records what changed, before and after: a condition change when
     * the condition is all that changed, a correction otherwise, nothing when nothing changed.
     * Location and quantities are never touched here.
     *
     * @throws ItemNotFoundException
     * @throws AcquisitionDateRefusedException when the acquisition date changes to one refused
     * @throws CatalogueEntryNotFoundException when the category does not exist
     * @throws InvalidArgumentException when a value is malformed or out of range
     */
    public function update(string $id, ItemDetailsDTO $data, ?string $actorId): InventoryItem;

    /**
     * Deletes an item made by mistake, with its movements, and releases its photo
     *
     * @throws ItemNotFoundException
     */
    public function delete(string $id): void;
}
