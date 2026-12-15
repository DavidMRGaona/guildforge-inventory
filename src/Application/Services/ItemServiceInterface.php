<?php

declare(strict_types=1);

namespace Modules\Inventory\Application\Services;

use InvalidArgumentException;
use Modules\Inventory\Application\DTOs\CountAdjustmentDTO;
use Modules\Inventory\Application\DTOs\ItemDetailsDTO;
use Modules\Inventory\Application\DTOs\NewItemDTO;
use Modules\Inventory\Application\DTOs\RelocationDTO;
use Modules\Inventory\Application\DTOs\RetirementDTO;
use Modules\Inventory\Domain\Entities\InventoryItem;
use Modules\Inventory\Domain\Exceptions\AcquisitionDateRefusedException;
use Modules\Inventory\Domain\Exceptions\CatalogueEntryNotFoundException;
use Modules\Inventory\Domain\Exceptions\ItemInClosingException;
use Modules\Inventory\Domain\Exceptions\ItemNotFoundException;
use Modules\Inventory\Domain\Exceptions\ItemValueTooHighException;
use Modules\Inventory\Domain\Exceptions\MovementDateRefusedException;
use Modules\Inventory\Domain\Exceptions\MovementRefusedException;

/**
 * The one way items are added, corrected, retired, relocated, counted again and deleted. Each
 * change and the movement that records it are written in one transaction, with the item's row
 * locked, and a photo the item lets go of is deleted once that transaction commits, unless
 * another item still uses it. Who may do it is the panel's to check; what may be done is checked here again.
 */
interface ItemServiceInterface
{
    /**
     * Adds the item with every unit in force and records its acquisition, dated on the acquisition
     * date or, when unknown, on today in the display zone. A known date is never after today nor
     * on or before the last closing, approved or not; an unknown one is always allowed.
     *
     * @throws AcquisitionDateRefusedException
     * @throws CatalogueEntryNotFoundException when the category or the location does not exist
     * @throws ItemValueTooHighException when the units times the unit value pass Money::MAX_CENTS
     * @throws InvalidArgumentException when a value is malformed or out of range
     */
    public function create(NewItemDTO $data, ?string $actorId): InventoryItem;

    /**
     * Corrects the details and records what changed, before and after: a condition change when
     * the condition is all that changed, a correction otherwise, nothing when nothing changed.
     * The category is recorded by its name. Location and quantities are never touched here. A
     * new acquisition date is only never after today: correcting it is allowed whatever the
     * closings, since an approved one keeps the copy it made.
     *
     * @throws ItemNotFoundException
     * @throws AcquisitionDateRefusedException when the acquisition date changes to one refused
     * @throws CatalogueEntryNotFoundException when the category does not exist
     * @throws ItemValueTooHighException when the units in force times the new unit value pass
     *                                   Money::MAX_CENTS, read under the lock
     * @throws InvalidArgumentException when a value is malformed or out of range
     */
    public function update(string $id, ItemDetailsDTO $data, ?string $actorId): InventoryItem;

    /**
     * Takes units out of force and records how many, why and when. One unit at least and never
     * more than are in force, all of them only when confirmed (checked under the lock, so units
     * retired meanwhile count); another reason needs a note.
     *
     * @throws ItemNotFoundException
     * @throws MovementRefusedException
     * @throws MovementDateRefusedException after today or on or before the last closing
     * @throws InvalidArgumentException when the reason or the date is malformed, or the note too long
     */
    public function retire(string $id, RetirementDTO $data, ?string $actorId): InventoryItem;

    /**
     * Moves every unit to another location and records both, by id and by their names now
     *
     * @throws ItemNotFoundException
     * @throws MovementRefusedException when nothing is in force or it is there already
     * @throws MovementDateRefusedException
     * @throws CatalogueEntryNotFoundException when the location does not exist
     * @throws InvalidArgumentException when the date is malformed or the note too long
     */
    public function relocate(string $id, RelocationDTO $data, ?string $actorId): InventoryItem;

    /**
     * Puts a miscounted quantity right, up or down, and records the difference with the note that
     * says why. The units acquired never change, and no unit left is a retirement.
     *
     * @throws ItemNotFoundException
     * @throws MovementRefusedException
     * @throws MovementDateRefusedException
     * @throws ItemValueTooHighException when that many units at the unit value pass Money::MAX_CENTS
     * @throws InvalidArgumentException when the date is malformed or the note too long
     */
    public function adjustCount(string $id, CountAdjustmentDTO $data, ?string $actorId): InventoryItem;

    /**
     * Deletes an item made by mistake, with its movements, and deletes its photo. An item that
     * was in any closing is never deleted, only retired.
     *
     * @throws ItemNotFoundException
     * @throws ItemInClosingException
     */
    public function delete(string $id): void;

    /**
     * Whether any closing, approved or not, copied the item: it cannot be deleted then
     */
    public function isInAnyClosing(string $id): bool;
}
