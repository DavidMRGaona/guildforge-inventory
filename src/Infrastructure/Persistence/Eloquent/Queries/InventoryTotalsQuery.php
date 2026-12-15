<?php

declare(strict_types=1);

namespace Modules\Inventory\Infrastructure\Persistence\Eloquent\Queries;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Expression;
use Illuminate\Database\QueryException;
use Modules\Inventory\Application\DTOs\InventoryTotalsDTO;
use Modules\Inventory\Domain\ValueObjects\CentsSum;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryItemModel;

/**
 * The totals of the items a query finds (the list's, with its filters and search), in one query.
 * The value is summed in whole cents, so SQLite's floating point never shows in it, and read
 * through CentsSum: a sum past what an integer holds is out of range, never cut nor a 500.
 *
 * PostgreSQL multiplies and adds in numeric, which never overflows, and answers it as text.
 * SQLite multiplies integers (a product past them turns into a float, read as out of range) and
 * refuses to add past them with "integer overflow": the totals are then asked again without the
 * value, which is out of range.
 */
final readonly class InventoryTotalsQuery
{
    /** Units times the unit value in cents, in numeric on PostgreSQL: `round()` leaves no decimals, so the sum reads "123" */
    private const string NUMERIC_CENTS = 'coalesce(sum(case when unit_value is null then 0 else quantity * round(unit_value * 100) end), 0)';

    /** The same in integers on SQLite, where `round()` answers a float */
    private const string INTEGER_CENTS = 'coalesce(sum(case when unit_value is null then 0 else quantity * cast(round(unit_value * 100) as bigint) end), 0)';

    /**
     * @param  Builder<InventoryItemModel>  $items
     */
    public function of(Builder $items): InventoryTotalsDTO
    {
        $cents = $items->getModel()->getConnection()->getDriverName() === 'pgsql' ? self::NUMERIC_CENTS : self::INTEGER_CENTS;

        try {
            $row = $this->totals($items, $cents);
        } catch (QueryException $e) {
            if (! str_contains($e->getMessage(), 'integer overflow')) {
                throw $e;
            }

            $row = $this->totals($items, 'null');
        }

        return new InventoryTotalsDTO(
            items: $this->integer($row->items ?? 0),
            units: $this->integer($row->units ?? 0),
            // Never null but when the sum was refused (the expression coalesces it)
            value: CentsSum::fromDatabase($row->cents ?? null)->money(),
            unvalued: $this->integer($row->unvalued ?? 0),
        );
    }

    /**
     * @param  Builder<InventoryItemModel>  $items
     * @param  literal-string  $cents
     */
    private function totals(Builder $items, string $cents): ?object
    {
        return $items->clone()
            ->reorder()
            ->toBase()
            // Replaces whatever columns the list selects
            ->select(new Expression(
                'count(*) as items, '
                .'coalesce(sum(quantity), 0) as units, '
                .$cents.' as cents, '
                .'coalesce(sum(case when unit_value is null then 1 else 0 end), 0) as unvalued'
            ))
            ->first();
    }

    /**
     * PostgreSQL answers sums of integers as bigints or numeric strings
     */
    private function integer(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }
}
