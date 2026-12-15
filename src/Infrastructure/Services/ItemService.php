<?php

declare(strict_types=1);

namespace Modules\Inventory\Infrastructure\Services;

use App\Application\Services\TimezoneServiceInterface;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Modules\Inventory\Application\DTOs\CountAdjustmentDTO;
use Modules\Inventory\Application\DTOs\ItemDetailsDTO;
use Modules\Inventory\Application\DTOs\NewItemDTO;
use Modules\Inventory\Application\DTOs\RelocationDTO;
use Modules\Inventory\Application\DTOs\RetirementDTO;
use Modules\Inventory\Application\Services\AcquisitionDateRule;
use Modules\Inventory\Application\Services\ItemPhotoFilesInterface;
use Modules\Inventory\Application\Services\ItemServiceInterface;
use Modules\Inventory\Application\Services\MovementDateRule;
use Modules\Inventory\Domain\Entities\Category;
use Modules\Inventory\Domain\Entities\InventoryItem;
use Modules\Inventory\Domain\Entities\Location;
use Modules\Inventory\Domain\Entities\Movement;
use Modules\Inventory\Domain\Enums\AcquisitionType;
use Modules\Inventory\Domain\Enums\DateRefusal;
use Modules\Inventory\Domain\Enums\ItemCondition;
use Modules\Inventory\Domain\Enums\RetirementReason;
use Modules\Inventory\Domain\Exceptions\AcquisitionDateRefusedException;
use Modules\Inventory\Domain\Exceptions\CatalogueEntryNotFoundException;
use Modules\Inventory\Domain\Exceptions\ItemInClosingException;
use Modules\Inventory\Domain\Exceptions\ItemNotFoundException;
use Modules\Inventory\Domain\Exceptions\MovementDateRefusedException;
use Modules\Inventory\Domain\Repositories\CategoryRepositoryInterface;
use Modules\Inventory\Domain\Repositories\ClosingRepositoryInterface;
use Modules\Inventory\Domain\Repositories\ItemRepositoryInterface;
use Modules\Inventory\Domain\Repositories\LocationRepositoryInterface;
use Modules\Inventory\Domain\Repositories\MovementRepositoryInterface;
use Modules\Inventory\Domain\ValueObjects\Barcode;
use Modules\Inventory\Domain\ValueObjects\ItemDetails;
use Modules\Inventory\Domain\ValueObjects\Money;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\InventoryWriteLock;

final readonly class ItemService implements ItemServiceInterface
{
    public function __construct(
        private ItemRepositoryInterface $items,
        private MovementRepositoryInterface $movements,
        private CategoryRepositoryInterface $categories,
        private LocationRepositoryInterface $locations,
        private AcquisitionDateRule $acquisitionDates,
        private MovementDateRule $movementDates,
        private TimezoneServiceInterface $timezones,
        private ItemPhotoFilesInterface $photos,
        private ClosingRepositoryInterface $closings,
        private InventoryWriteLock $writeLock,
    ) {}

    public function create(NewItemDTO $data, ?string $actorId): InventoryItem
    {
        $details = $this->details($data->details);
        $this->assertAcquisitionDateAllowed($this->acquisitionDates->refusal($details->acquiredOn));

        if (! $this->locations->find($data->locationId) instanceof Location) {
            throw CatalogueEntryNotFoundException::withId($data->locationId);
        }

        $item = InventoryItem::acquire(Str::uuid7()->toString(), $details, $data->locationId, $data->initialQuantity, $actorId);

        DB::transaction(function () use ($item, $actorId): void {
            // Checked again with no closing made meanwhile: one made since the first check refuses it
            $this->writeLock->forWriting();
            $this->assertAcquisitionDateAllowed($this->acquisitionDates->refusal($item->details->acquiredOn));

            $this->items->save($item);
            $this->movements->record(Movement::acquired(
                Str::uuid7()->toString(),
                $item->id,
                $item->initialQuantity,
                $item->details->acquiredOn ?? $this->timezones->today(),
                $actorId,
            ));
        });

        return $item;
    }

    public function update(string $id, ItemDetailsDTO $data, ?string $actorId): InventoryItem
    {
        $details = $this->details($data);

        return DB::transaction(function () use ($id, $details, $actorId): InventoryItem {
            $item = $this->items->findForUpdate($id) ?? throw ItemNotFoundException::withId($id);
            $previousImage = $item->details->imagePublicId;

            // Only a new date is checked, and only never after today: correcting it is always
            // allowed, since a closing keeps the copy it made
            if ($details->acquiredOn?->format('Y-m-d') !== $item->details->acquiredOn?->format('Y-m-d')) {
                $this->assertAcquisitionDateAllowed($this->acquisitionDates->correctionRefusal($details->acquiredOn));
            }

            $changes = $item->revise($details);

            if ($changes === []) {
                return $item;
            }

            // Read before saving, while the item still holds the category it leaves
            $changes = $this->withCategoryNames($changes);
            $this->items->save($item);
            $this->movements->record(Movement::revision(
                Str::uuid7()->toString(),
                $item->id,
                $changes,
                $this->timezones->today(),
                $actorId,
            ));

            if ($previousImage !== null && $previousImage !== $item->details->imagePublicId) {
                // Replaced or taken away: deleted after the commit, once no item uses it
                $this->photos->deleteWhenUnused($previousImage);
            }

            return $item;
        });
    }

    public function retire(string $id, RetirementDTO $data, ?string $actorId): InventoryItem
    {
        $reason = RetirementReason::tryFrom($data->reason) ?? throw new InvalidArgumentException('Unknown retirement reason');
        $occurredOn = $this->movementDate($data->occurredOn);

        return DB::transaction(function () use ($id, $data, $reason, $occurredOn, $actorId): InventoryItem {
            // No closing made meanwhile: one made since the first check refuses it
            $this->writeLock->forWriting();
            $item = $this->items->findForUpdate($id) ?? throw ItemNotFoundException::withId($id);
            $this->assertMovementDateAllowed($occurredOn);
            // Checked against the units in force now, under the lock, whatever the form offered
            $item->retire($data->units, $data->everyUnitConfirmed);
            $movement = Movement::retired(Str::uuid7()->toString(), $item->id, $data->units, $reason, $occurredOn, $data->note, $actorId);

            $this->items->save($item);
            $this->movements->record($movement);

            return $item;
        });
    }

    public function relocate(string $id, RelocationDTO $data, ?string $actorId): InventoryItem
    {
        $occurredOn = $this->movementDate($data->occurredOn);

        return DB::transaction(function () use ($id, $data, $occurredOn, $actorId): InventoryItem {
            // No closing made meanwhile: one made since the first check refuses it
            $this->writeLock->forWriting();
            $item = $this->items->findForUpdate($id) ?? throw ItemNotFoundException::withId($id);
            $this->assertMovementDateAllowed($occurredOn);
            $from = $this->locations->find($item->locationId) ?? throw CatalogueEntryNotFoundException::withId($item->locationId);
            $item->relocate($data->locationId);
            $to = $this->locations->find($data->locationId) ?? throw CatalogueEntryNotFoundException::withId($data->locationId);
            $movement = Movement::relocated(Str::uuid7()->toString(), $item->id, $from, $to, $occurredOn, $data->note, $actorId);

            // A location deleted meanwhile is stopped here by the foreign key
            $this->items->save($item);
            $this->movements->record($movement);

            return $item;
        });
    }

    public function adjustCount(string $id, CountAdjustmentDTO $data, ?string $actorId): InventoryItem
    {
        $occurredOn = $this->movementDate($data->occurredOn);

        return DB::transaction(function () use ($id, $data, $occurredOn, $actorId): InventoryItem {
            // No closing made meanwhile: one made since the first check refuses it
            $this->writeLock->forWriting();
            $item = $this->items->findForUpdate($id) ?? throw ItemNotFoundException::withId($id);
            $this->assertMovementDateAllowed($occurredOn);
            $difference = $item->adjustCount($data->quantity);
            $movement = Movement::countAdjusted(Str::uuid7()->toString(), $item->id, $difference, $occurredOn, $data->note, $actorId);

            $this->items->save($item);
            $this->movements->record($movement);

            return $item;
        });
    }

    public function delete(string $id): void
    {
        DB::transaction(function () use ($id): void {
            // No closing made meanwhile: one copying it waits for this, or this for it and refuses
            $this->writeLock->forWriting();
            $item = $this->items->findForUpdate($id) ?? throw ItemNotFoundException::withId($id);

            if ($this->closings->anyHolds($id)) {
                throw ItemInClosingException::withId($id);
            }

            $this->items->delete($id);

            if ($item->details->imagePublicId !== null) {
                // After the commit, once no item uses it: one copied by «Código de barras» may be shared
                $this->photos->deleteWhenUnused($item->details->imagePublicId);
            }
        });
    }

    /**
     * @throws CatalogueEntryNotFoundException
     * @throws InvalidArgumentException
     */
    private function details(ItemDetailsDTO $data): ItemDetails
    {
        if (! $this->categories->find($data->categoryId) instanceof Category) {
            throw CatalogueEntryNotFoundException::withId($data->categoryId);
        }

        return new ItemDetails(
            name: $data->name,
            description: $data->description,
            categoryId: $data->categoryId,
            condition: ItemCondition::tryFrom($data->condition) ?? throw new InvalidArgumentException('Unknown item condition'),
            acquisitionType: AcquisitionType::tryFrom($data->acquisitionType) ?? throw new InvalidArgumentException('Unknown acquisition type'),
            acquiredOn: $this->date($data->acquiredOn),
            unitValue: $this->money($data->unitValue),
            voucherReference: $data->voucherReference,
            bookValue: $this->money($data->bookValue),
            encumbrances: $data->encumbrances,
            notes: $data->notes,
            imagePublicId: $data->imagePublicId,
            barcode: $data->barcode === null || trim($data->barcode) === '' ? null : Barcode::fromString($data->barcode),
        );
    }

    public function isInAnyClosing(string $id): bool
    {
        return $this->closings->anyHolds($id);
    }

    /**
     * @throws AcquisitionDateRefusedException
     */
    private function assertAcquisitionDateAllowed(?DateRefusal $refusal): void
    {
        if ($refusal instanceof DateRefusal) {
            throw AcquisitionDateRefusedException::because($refusal);
        }
    }

    /**
     * The day a retirement, relocation or count adjustment happened, as MovementDateRule allows
     * it: never after today, and after the last closing. Checked first, and again inside the
     * transaction (assertMovementDateAllowed) once no closing can be made until it ends
     *
     * @throws MovementDateRefusedException
     * @throws InvalidArgumentException when it is not a date written as Y-m-d
     */
    private function movementDate(string $day): DateTimeImmutable
    {
        $date = $this->date($day) ?? throw new InvalidArgumentException('A movement needs a date');
        $this->assertMovementDateAllowed($date);

        return $date;
    }

    /**
     * @throws MovementDateRefusedException
     */
    private function assertMovementDateAllowed(DateTimeImmutable $occurredOn): void
    {
        $refusal = $this->movementDates->refusal($occurredOn);

        if ($refusal instanceof DateRefusal) {
            throw MovementDateRefusedException::because($refusal);
        }
    }

    /**
     * A correction keeps the category by its name, as it was called then, so the history reads
     * the same after it is renamed or deleted; every other field keeps its place
     *
     * @param  array<string, array{from: string|null, to: string|null}>  $changes
     * @return non-empty-array<string, array{from: string|null, to: string|null}>
     */
    private function withCategoryNames(array $changes): array
    {
        $named = [];

        foreach ($changes as $field => $change) {
            if ($field === 'category_id') {
                $named['category'] = ['from' => $this->categoryName($change['from']), 'to' => $this->categoryName($change['to'])];

                continue;
            }

            $named[$field] = $change;
        }

        /** @var non-empty-array<string, array{from: string|null, to: string|null}> $named */
        return $named;
    }

    private function categoryName(?string $id): ?string
    {
        return $id === null ? null : $this->categories->find($id)?->name->value;
    }

    private function date(?string $day): ?DateTimeImmutable
    {
        if ($day === null || trim($day) === '') {
            return null;
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', trim($day));

        if (! $date instanceof DateTimeImmutable || $date->format('Y-m-d') !== trim($day)) {
            throw new InvalidArgumentException('A date is written as Y-m-d');
        }

        return $date;
    }

    private function money(?string $amount): ?Money
    {
        return $amount === null || trim($amount) === '' ? null : Money::fromDecimal($amount);
    }
}
