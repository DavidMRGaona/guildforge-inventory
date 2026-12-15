<?php

declare(strict_types=1);

namespace Modules\Inventory\Infrastructure\Persistence\Eloquent\Queries;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Expression;
use Modules\Inventory\Application\DTOs\InventoryTotalsDTO;
use Modules\Inventory\Domain\ValueObjects\CentsSum;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryItemModel;

/**
 * The totals of the items a query finds (the list's, with its filters and search), in one query.
 * The value is summed in whole cents, so SQLite's floating point never shows in it. Each item is
 * worth at most Money::MAX_CENTS, so its row fits in a bigint; PostgreSQL adds bigints as
 * numeric, which is read as text through CentsSum: a sum past what an integer holds is out of
 * range, never cut.
 */
final readonly class InventoryTotalsQuery
{
    /**
     * @param  Builder<InventoryItemModel>  $items
     */
    public function of(Builder $items): InventoryTotalsDTO
    {
        $row = $items->clone()
            ->reorder()
            ->toBase()
            // Replaces whatever columns the list selects
            ->select(new Expression(
                'count(*) as items, '
                .'coalesce(sum(quantity), 0) as units, '
                .'coalesce(sum(case when unit_value is null then 0 else quantity * cast(round(unit_value * 100) as bigint) end), 0) as cents, '
                .'coalesce(sum(case when unit_value is null then 1 else 0 end), 0) as unvalued'
            ))
            ->first();

        return new InventoryTotalsDTO(
            items: $this->integer($row->items ?? 0),
            units: $this->integer($row->units ?? 0),
            value: CentsSum::fromDatabase($row->cents ?? 0)->money(),
            unvalued: $this->integer($row->unvalued ?? 0),
        );
    }

    /**
     * PostgreSQL answers sums of bigints as numeric strings
     */
    private function integer(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }
}
