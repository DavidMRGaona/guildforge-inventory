<?php

declare(strict_types=1);

namespace Modules\Inventory\Infrastructure\Services\Import;

use App\Application\Services\TimezoneServiceInterface;
use App\Application\Spreadsheets\DTOs\SpreadsheetDTO;
use DateTimeImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Inventory\Application\DTOs\CategoryDataDTO;
use Modules\Inventory\Application\DTOs\Import\ItemImportPreviewDTO;
use Modules\Inventory\Application\DTOs\Import\ItemImportResultDTO;
use Modules\Inventory\Application\DTOs\InventoryTotalsDTO;
use Modules\Inventory\Application\DTOs\LocationDataDTO;
use Modules\Inventory\Application\Services\CategoryServiceInterface;
use Modules\Inventory\Application\Services\ItemImportServiceInterface;
use Modules\Inventory\Application\Services\LocationServiceInterface;
use Modules\Inventory\Application\Services\MovementDateRule;
use Modules\Inventory\Domain\Entities\InventoryItem;
use Modules\Inventory\Domain\Entities\Movement;
use Modules\Inventory\Domain\Enums\AcquisitionType;
use Modules\Inventory\Domain\Enums\DateRefusal;
use Modules\Inventory\Domain\Enums\ItemCondition;
use Modules\Inventory\Domain\Exceptions\CatalogueEntryNotFoundException;
use Modules\Inventory\Domain\Exceptions\CatalogueNameTakenException;
use Modules\Inventory\Domain\Exceptions\ItemImportFailedException;
use Modules\Inventory\Domain\Exceptions\MovementDateRefusedException;
use Modules\Inventory\Domain\Repositories\ItemRepositoryInterface;
use Modules\Inventory\Domain\Repositories\MovementRepositoryInterface;
use Modules\Inventory\Domain\ValueObjects\CatalogueName;
use Modules\Inventory\Domain\ValueObjects\ItemDetails;
use Modules\Inventory\Domain\ValueObjects\Money;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\InventoryWriteLock;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryCategoryModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryLocationModel;

final readonly class ItemImportService implements ItemImportServiceInterface
{
    public function __construct(
        private ItemRepositoryInterface $items,
        private MovementRepositoryInterface $movements,
        private CategoryServiceInterface $categories,
        private LocationServiceInterface $locations,
        private MovementDateRule $movementDates,
        private TimezoneServiceInterface $timezones,
        private InventoryWriteLock $writeLock,
    ) {}

    public function preview(SpreadsheetDTO $sheet): ItemImportPreviewDTO
    {
        return $this->analyse($sheet, $this->timezones->today())['preview'];
    }

    public function import(SpreadsheetDTO $sheet, ?string $actorId): ItemImportResultDTO
    {
        // The day of the import: the movements record when the items were registered, so they
        // follow the date rule of every movement, while acquisition dates may be any past day
        $today = $this->timezones->today();
        ['preview' => $preview, 'rows' => $rows] = $this->analyse($sheet, $today);

        if (! $preview->canImport()) {
            return new ItemImportResultDTO(false, $preview);
        }

        try {
            DB::transaction(function () use ($rows, $today, $actorId): void {
                // Checked again with no closing made meanwhile: one made since the preview refuses it
                $this->writeLock->forWriting();
                $refusal = $this->movementDates->refusal($today);

                if ($refusal instanceof DateRefusal) {
                    throw MovementDateRefusedException::because($refusal);
                }

                $categoryIds = $this->catalogueIds($rows, 'category');
                $locationIds = $this->catalogueIds($rows, 'location');

                foreach ($rows as $row) {
                    $this->write($row, $categoryIds, $locationIds, $today, $actorId);
                }
            });
        } catch (MovementDateRefusedException $refused) {
            // Closed meanwhile: the preview says why, as it would have had it been closed before
            return new ItemImportResultDTO(false, new ItemImportPreviewDTO(
                problems: $preview->problems,
                missingColumns: $preview->missingColumns,
                repeatedColumns: $preview->repeatedColumns,
                unknownColumns: $preview->unknownColumns,
                newCategories: $preview->newCategories,
                newLocations: $preview->newLocations,
                totals: $preview->totals,
                importDateRefusal: $refused->reason,
                totalTooHigh: $preview->totalTooHigh,
            ));
        } catch (QueryException|CatalogueNameTakenException|CatalogueEntryNotFoundException $exception) {
            // Rolled back: nothing of the file was kept
            throw ItemImportFailedException::after($exception);
        }

        return new ItemImportResultDTO(true, $preview);
    }

    /**
     * Every row read and checked, and what importing them would do now
     *
     * @return array{preview: ItemImportPreviewDTO, rows: list<ParsedImportRow>}
     */
    private function analyse(SpreadsheetDTO $sheet, DateTimeImmutable $today): array
    {
        $headers = ItemImportHeaders::resolve(array_map(strval(...), $sheet->headers));
        $dateRefusal = $this->movementDates->refusal($today);

        // Without every required column, each named once, the rows cannot be read: the header first
        if (! $headers->areUsable()) {
            return ['preview' => new ItemImportPreviewDTO(
                problems: [],
                missingColumns: $headers->missing,
                repeatedColumns: $headers->repeated,
                unknownColumns: $headers->unknown,
                newCategories: [],
                newLocations: [],
                totals: new InventoryTotalsDTO(0, 0, Money::zero(), 0),
                importDateRefusal: $dateRefusal,
            ), 'rows' => []];
        }

        $problems = [];
        $valid = [];
        $newCategories = new NewCatalogueNames($this->storedNames(InventoryCategoryModel::query()->pluck('name')->all()));
        $newLocations = new NewCatalogueNames($this->storedNames(InventoryLocationModel::query()->pluck('name')->all()));
        $units = 0;
        $value = Money::zero();
        $unvalued = 0;
        $totalTooHigh = false;

        foreach ($sheet->rows as $sheetRow) {
            $row = ItemImportRowParser::parse($sheetRow, $headers, $today);
            array_push($problems, ...$row->problems);
            // A name that can be read is told even on a row with other problems, so a typo shows at once
            $newCategories->note($row->category);
            $newLocations->note($row->location);

            if (! $row->isValid() || $row->quantity === null) {
                continue;
            }

            $valid[] = $row;
            $units += $row->quantity;

            if ($row->unitValue instanceof Money) {
                // Each row fits in an amount (the parser saw to it); the sum is compared before adding
                $rowValue = $row->unitValue->times($row->quantity);

                if ($rowValue->cents > Money::MAX_CENTS - $value->cents) {
                    $totalTooHigh = true;
                } else {
                    $value = $value->plus($rowValue);
                }
            } else {
                $unvalued++;
            }
        }

        return ['preview' => new ItemImportPreviewDTO(
            problems: $problems,
            missingColumns: [],
            repeatedColumns: [],
            unknownColumns: $headers->unknown,
            newCategories: $newCategories->names(),
            newLocations: $newLocations->names(),
            totals: new InventoryTotalsDTO(count($valid), $units, $value, $unvalued),
            importDateRefusal: $dateRefusal,
            totalTooHigh: $totalTooHigh,
        ), 'rows' => $valid];
    }

    /**
     * The id of each category or location the rows name, by comparison key: read again inside
     * the transaction, and created through their service when they do not exist yet
     *
     * @param  list<ParsedImportRow>  $rows
     * @param  'category'|'location'  $kind
     * @return array<string, string>
     *
     * @throws CatalogueNameTakenException when somebody creates the same name meanwhile
     */
    private function catalogueIds(array $rows, string $kind): array
    {
        $model = $kind === 'category' ? InventoryCategoryModel::class : InventoryLocationModel::class;
        $ids = [];

        foreach ($model::query()->get(['id', 'name']) as $entry) {
            $ids[mb_strtolower(CatalogueName::normalise($entry->name))] ??= $entry->id;
        }

        foreach ($rows as $row) {
            $name = $kind === 'category' ? $row->category : $row->location;

            if (! $name instanceof CatalogueName || isset($ids[$name->comparisonKey()])) {
                continue;
            }

            $ids[$name->comparisonKey()] = $kind === 'category'
                ? $this->categories->create(new CategoryDataDTO($name->value))->id
                : $this->locations->create(new LocationDataDTO($name->value, null))->id;
        }

        return $ids;
    }

    /**
     * @param  array<string, string>  $categoryIds
     * @param  array<string, string>  $locationIds
     */
    private function write(ParsedImportRow $row, array $categoryIds, array $locationIds, DateTimeImmutable $today, ?string $actorId): void
    {
        // Only valid rows reach here: every value a required column gives is set
        if ($row->name === null || ! $row->category instanceof CatalogueName || ! $row->location instanceof CatalogueName || $row->quantity === null
            || ! $row->condition instanceof ItemCondition || ! $row->acquisitionType instanceof AcquisitionType) {
            return;
        }

        $details = new ItemDetails(
            name: $row->name,
            description: $row->description,
            categoryId: $categoryIds[$row->category->comparisonKey()],
            condition: $row->condition,
            acquisitionType: $row->acquisitionType,
            acquiredOn: $row->acquiredOn,
            unitValue: $row->unitValue,
            voucherReference: $row->voucherReference,
            bookValue: $row->bookValue,
            encumbrances: $row->encumbrances,
            notes: $row->notes,
            imagePublicId: null,
            barcode: $row->barcode,
        );

        $item = InventoryItem::acquire(Str::uuid7()->toString(), $details, $locationIds[$row->location->comparisonKey()], $row->quantity, $actorId);
        $this->items->save($item);
        $this->movements->record(Movement::imported(Str::uuid7()->toString(), $item->id, $row->quantity, $today, $actorId));
    }

    /**
     * @param  array<array-key, mixed>  $names
     * @return list<string>
     */
    private function storedNames(array $names): array
    {
        return array_values(array_filter($names, is_string(...)));
    }
}
