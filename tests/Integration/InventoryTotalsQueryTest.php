<?php

declare(strict_types=1);

namespace Modules\Inventory\Tests\Integration;

use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryItemModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Queries\InventoryTotalsQuery;
use Modules\Inventory\Tests\Support\CreatesInventoryItems;
use Tests\Support\Modules\ModuleTestCase;

/**
 * The totals sum the value of valued items only, in exact cents, and count the rest apart
 */
final class InventoryTotalsQueryTest extends ModuleTestCase
{
    use CreatesInventoryItems;

    protected ?string $moduleName = 'inventory';

    protected bool $autoEnableModule = true;

    public function test_valued_and_unvalued_items_are_told_apart(): void
    {
        $this->anItem(['quantity' => 3, 'unit_value' => '0.10']);
        $this->anItem(['quantity' => 2, 'unit_value' => '1234.55']);
        $this->anItem(['quantity' => 5, 'unit_value' => null]);

        $totals = (new InventoryTotalsQuery)->of(InventoryItemModel::query()->orderBy('name'));

        $this->assertSame(3, $totals->items);
        $this->assertSame(10, $totals->units);
        // 0.30 + 2469.10, without a floating point cent lost
        $this->assertSame(246_940, $totals->value?->cents);
        $this->assertSame(1, $totals->unvalued);
        $this->assertSame(2, $totals->valued());
    }

    public function test_they_follow_the_query_given(): void
    {
        $this->anItem(['quantity' => 3, 'unit_value' => '10']);
        $this->anItem(['quantity' => 0, 'unit_value' => null]);

        $totals = (new InventoryTotalsQuery)->of(InventoryItemModel::query()->where('quantity', '>', 0));

        $this->assertSame(1, $totals->items);
        $this->assertSame(0, $totals->unvalued);
        $this->assertSame('30.00', $totals->value?->toDecimal());
    }

    public function test_nothing_found_adds_up_to_nothing(): void
    {
        $totals = (new InventoryTotalsQuery)->of(InventoryItemModel::query());

        $this->assertSame(0, $totals->items);
        $this->assertSame(0, $totals->units);
        $this->assertSame(0, $totals->value?->cents);
    }
}
