<?php

declare(strict_types=1);

namespace Modules\Inventory\Infrastructure\Export;

use DateTimeImmutable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Modules\Inventory\Domain\ValueObjects\CentsSum;
use Modules\Inventory\Domain\ValueObjects\Money;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryClosingItemModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryClosingModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryItemModel;

/**
 * The sheets the panel downloads: the items a query finds (the list's, with its filters and
 * search) and the copy a closing keeps, never the items as they are now. Both have the same
 * columns, the fields of an item in the language shown; notes and photos stay out.
 */
final readonly class InventoryExportTables
{
    /** Rows read from the database at a time */
    private const int BATCH = 500;

    private const array COLUMNS = [
        'name',
        'description',
        'category',
        'location',
        'units',
        'condition',
        'acquisition_type',
        'acquired_on',
        'unit_value',
        'total_value',
        'voucher_reference',
        'book_value',
        'encumbrances',
    ];

    /**
     * @param  Builder<InventoryItemModel>  $items
     */
    public function current(Builder $items, DateTimeInterface $day): ExportTable
    {
        $query = $items->clone()
            ->with(['category', 'location'])
            // After the list's own order, so batches never skip nor repeat a row
            ->orderBy($items->getModel()->qualifyColumn('id'));

        return new ExportTable(
            $this->headers(),
            $query->lazy(self::BATCH)->map(fn (InventoryItemModel $item): array => $this->itemRow($item)),
            ExportFileName::current($day),
            __('inventory::messages.export.sheet').' '.$day->format('d/m/Y'),
        );
    }

    public function closing(InventoryClosingModel $closing): ExportTable
    {
        $query = $closing->items()->orderBy('category_name')->orderBy('name')->orderBy('id');

        return new ExportTable(
            $this->headers(),
            $query->lazy(self::BATCH)->map(fn (InventoryClosingItemModel $item): array => $this->copyRow($item)),
            ExportFileName::closing($closing->label),
            // As the sheet to print is called
            (string) __('inventory::messages.closings.print.title', ['label' => $closing->label]),
        );
    }

    /**
     * @return list<string>
     */
    private function headers(): array
    {
        return array_map(
            static fn (string $column): string => (string) __('inventory::messages.export.columns.'.$column),
            self::COLUMNS,
        );
    }

    /**
     * @return list<string|int|Money|DateTimeInterface|null>
     */
    private function itemRow(InventoryItemModel $item): array
    {
        $unitValue = $this->amount($item->unit_value);

        return $this->row(
            name: $item->name,
            description: $item->description,
            category: (string) $item->category?->name,
            location: (string) $item->location?->name,
            units: $item->quantity,
            condition: $item->condition,
            acquisitionType: $item->acquisition_type,
            acquiredOn: $item->acquired_on,
            unitValue: $unitValue,
            totalValue: $unitValue instanceof Money ? $this->total(CentsSum::product($unitValue->cents, $item->quantity)) : null,
            voucherReference: $item->voucher_reference,
            bookValue: $this->amount($item->book_value),
            encumbrances: $item->encumbrances,
        );
    }

    /**
     * @return list<string|int|Money|DateTimeInterface|null>
     */
    private function copyRow(InventoryClosingItemModel $item): array
    {
        return $this->row(
            name: $item->name,
            description: $item->description,
            category: $item->category_name,
            location: $item->location_name,
            units: $item->quantity,
            condition: $item->condition,
            acquisitionType: $item->acquisition_type,
            acquiredOn: $item->acquired_on,
            unitValue: $this->amount($item->unit_value),
            totalValue: $item->total_value_cents === null ? null : $this->total(CentsSum::zero()->plus($item->total_value_cents)),
            voucherReference: $item->voucher_reference,
            bookValue: $this->amount($item->book_value),
            encumbrances: $item->encumbrances,
        );
    }

    /**
     * @return list<string|int|Money|DateTimeInterface|null>
     */
    private function row(
        string $name,
        ?string $description,
        string $category,
        string $location,
        int $units,
        string $condition,
        string $acquisitionType,
        ?DateTimeInterface $acquiredOn,
        ?Money $unitValue,
        Money|string|null $totalValue,
        ?string $voucherReference,
        ?Money $bookValue,
        ?string $encumbrances,
    ): array {
        return [
            $name,
            $description,
            $category,
            $location,
            $units,
            $this->choice('conditions', $condition),
            $this->choice('acquisition_types', $acquisitionType),
            $acquiredOn instanceof DateTimeInterface ? DateTimeImmutable::createFromInterface($acquiredOn) : null,
            $unitValue,
            $totalValue,
            $voucherReference,
            $bookValue,
            $encumbrances,
        ];
    }

    /**
     * An amount as stored ("1234.50"); null when there is none
     */
    private function amount(?string $stored): ?Money
    {
        return $stored !== null && Money::isDecimal($stored) ? Money::fromDecimal($stored) : null;
    }

    /**
     * A total, or the words for one past what an integer holds: never a float nor an error
     */
    private function total(CentsSum $sum): Money|string
    {
        return $sum->money() ?? (string) __('inventory::messages.export.out_of_range');
    }

    /**
     * The name of a stored choice in the language shown, or the value itself when unknown
     */
    private function choice(string $group, string $value): string
    {
        $key = 'inventory::messages.items.'.$group.'.'.$value;
        $text = __($key);

        return is_string($text) && $text !== $key ? $text : $value;
    }
}
