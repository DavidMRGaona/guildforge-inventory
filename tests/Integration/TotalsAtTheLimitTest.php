<?php

declare(strict_types=1);

namespace Modules\Inventory\Tests\Integration;

use Modules\Inventory\Application\Services\ClosingServiceInterface;
use Modules\Inventory\Domain\Entities\InventoryItem;
use Modules\Inventory\Domain\Enums\ClosingRefusal;
use Modules\Inventory\Domain\Exceptions\ClosingRefusedException;
use Modules\Inventory\Domain\Repositories\ClosingRepositoryInterface;
use Modules\Inventory\Domain\ValueObjects\Money;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryClosingModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryItemModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryMovementModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Queries\InventoryTotalsQuery;
use Modules\Inventory\Tests\Support\CreatesInventoryItems;
use Tests\Support\Modules\ModuleTestCase;

/**
 * Totals of many items at the largest value add up exactly, and a total past what an integer of
 * cents holds is told as such (the list) or refuses the closing: never cut, never a 500
 */
final class TotalsAtTheLimitTest extends ModuleTestCase
{
    use CreatesInventoryItems;

    protected ?string $moduleName = 'inventory';

    protected bool $autoEnableModule = true;

    /** Units that, at the largest unit value a column holds, are worth just under PHP_INT_MAX cents */
    private const int UNITS_NEAR_THE_LIMIT = 9_000_000;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-06-15 10:00:00');
        $this->aCategory();
        $this->aLocation();
    }

    public function test_the_list_adds_many_items_at_the_largest_value_exactly(): void
    {
        $this->manyItems(1500, ['quantity' => 1, 'unit_value' => '9999999999.99']);
        $this->manyItems(500, ['quantity' => InventoryItem::MAX_UNITS, 'unit_value' => Money::largestFitting(InventoryItem::MAX_UNITS)->toDecimal()]);

        $totals = (new InventoryTotalsQuery)->of(InventoryItemModel::query());

        $this->assertSame(2000, $totals->items);
        $this->assertSame(1500 + 500 * InventoryItem::MAX_UNITS, $totals->units);
        $this->assertSame(
            1500 * Money::MAX_CENTS + 500 * InventoryItem::MAX_UNITS * Money::largestFitting(InventoryItem::MAX_UNITS)->cents,
            $totals->value?->cents,
        );
    }

    public function test_the_list_tells_a_total_past_what_an_integer_holds_as_out_of_range(): void
    {
        // Rows written around the module: two of them already pass what an integer holds
        $this->manyItems(2, ['quantity' => self::UNITS_NEAR_THE_LIMIT, 'unit_value' => '9999999999.99']);

        $totals = (new InventoryTotalsQuery)->of(InventoryItemModel::query());

        $this->assertSame(2, $totals->items);
        $this->assertSame(2 * self::UNITS_NEAR_THE_LIMIT, $totals->units);
        $this->assertNull($totals->value);
    }

    public function test_the_list_tells_a_row_past_what_a_bigint_holds_as_out_of_range(): void
    {
        // One row written around the module whose units times its value already pass a bigint
        $this->manyItems(1, ['quantity' => 2_000_000_000, 'unit_value' => '9999999999.99']);
        $this->manyItems(1, ['quantity' => 3, 'unit_value' => null]);

        $totals = (new InventoryTotalsQuery)->of(InventoryItemModel::query());

        $this->assertSame(2, $totals->items);
        $this->assertSame(2_000_000_003, $totals->units);
        $this->assertSame(1, $totals->unvalued);
        $this->assertNull($totals->value);
    }

    public function test_closing_many_items_at_the_largest_value_adds_them_up_exactly(): void
    {
        $this->manyItems(1000, ['quantity' => 1, 'unit_value' => '9999999999.99']);

        $preview = $this->service()->preview('2025-12-31');
        $closing = $this->service()->close('Ejercicio 2025', '2025-12-31', null);

        $this->assertSame(1000 * Money::MAX_CENTS, $preview->value?->cents);
        $this->assertSame(1000 * Money::MAX_CENTS, $closing->totalValue->cents);
        $this->assertSame(1000 * Money::MAX_CENTS, InventoryClosingModel::query()->value('total_value_cents'));
    }

    public function test_a_total_out_of_range_is_told_by_the_preview_and_refuses_the_closing(): void
    {
        $this->manyItems(2, ['quantity' => self::UNITS_NEAR_THE_LIMIT, 'unit_value' => '9999999999.99']);

        $preview = $this->service()->preview('2025-12-31');

        $this->assertNull($preview->value);
        $this->assertSame(2, $preview->items);
        $this->assertSame(2 * self::UNITS_NEAR_THE_LIMIT, $preview->units);

        try {
            $this->service()->close('Ejercicio 2025', '2025-12-31', null);
            $this->fail('A closing was stored with a total out of range');
        } catch (ClosingRefusedException $refused) {
            $this->assertSame(ClosingRefusal::TotalOutOfRange, $refused->reason);
        }

        $this->assertSame(0, InventoryClosingModel::query()->count());
    }

    public function test_copies_of_items_worth_more_then_than_now_that_add_up_past_an_integer_refuse_the_closing(): void
    {
        // 93 items of one unit at the largest value, each with 99 999 units retired after the day:
        // then they were 100 000 units each, and together worth more than an integer of cents holds
        $this->manyItems(93, ['quantity' => 1, 'initial_quantity' => InventoryItem::MAX_UNITS, 'unit_value' => '9999999999.99', 'acquired_on' => '2025-01-10']);

        foreach (InventoryItemModel::query()->pluck('id') as $id) {
            InventoryMovementModel::query()->create(['item_id' => $id, 'type' => 'retired', 'quantity_delta' => 1 - InventoryItem::MAX_UNITS, 'retirement_reason' => 'sold', 'occurred_on' => '2026-02-01']);
        }

        $preview = $this->service()->preview('2025-12-31');

        $this->assertSame(93 * InventoryItem::MAX_UNITS, $preview->units);
        $this->assertNull($preview->value);

        try {
            $this->service()->close('Ejercicio 2025', '2025-12-31', null);
            $this->fail('A closing was stored with a total out of range');
        } catch (ClosingRefusedException $refused) {
            $this->assertSame(ClosingRefusal::TotalOutOfRange, $refused->reason);
        }
    }

    public function test_a_closing_counts_more_units_than_an_integer_column_holds(): void
    {
        // About 21 500 items of 100 000 units; two rows written around the module stand for them
        $this->manyItems(2, ['quantity' => 1_500_000_000]);

        $closing = $this->service()->close('Ejercicio 2025', '2025-12-31', null);

        $this->assertSame(3_000_000_000, $closing->unitsCount);
        $this->assertSame(3_000_000_000, InventoryClosingModel::query()->value('units_count'));
        $this->assertSame(3_000_000_000, app(ClosingRepositoryInterface::class)->find($closing->id)?->unitsCount);
    }

    private function service(): ClosingServiceInterface
    {
        return app(ClosingServiceInterface::class);
    }
}
