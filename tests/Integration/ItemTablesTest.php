<?php

declare(strict_types=1);

namespace Modules\Inventory\Tests\Integration;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryMovementModel;
use Modules\Inventory\Tests\Support\CreatesInventoryItems;
use Tests\Support\Modules\ModuleTestCase;

/**
 * The tables of the items and their movements, as enabling the module leaves them. The
 * movements table has every column of the design already, those of later kinds of movement too.
 */
final class ItemTablesTest extends ModuleTestCase
{
    use CreatesInventoryItems;

    protected ?string $moduleName = 'inventory';

    protected bool $autoEnableModule = true;

    public function test_the_items_table_has_its_columns_and_starts_empty(): void
    {
        $this->assertTrue(Schema::hasColumns('inventory_items', [
            'id', 'name', 'description', 'category_id', 'location_id', 'quantity', 'initial_quantity',
            'condition', 'acquisition_type', 'acquired_on', 'unit_value', 'voucher_reference', 'book_value',
            'encumbrances', 'notes', 'image_public_id', 'created_by', 'created_at', 'updated_at',
        ]));
        $this->assertSame(0, DB::table('inventory_items')->count());
    }

    public function test_the_movements_table_has_every_column_of_the_design(): void
    {
        $this->assertTrue(Schema::hasColumns('inventory_movements', [
            'id', 'item_id', 'type', 'quantity_delta', 'retirement_reason', 'from_location_id', 'to_location_id',
            'changes', 'occurred_on', 'note', 'actor_id', 'created_at',
        ]));
        $this->assertFalse(Schema::hasColumn('inventory_movements', 'updated_at'));
        $this->assertSame(0, DB::table('inventory_movements')->count());
    }

    public function test_amounts_keep_their_two_decimals(): void
    {
        $item = $this->anItem(['unit_value' => '1234567.89', 'book_value' => '0.10']);

        $item->refresh();
        $this->assertSame('1234567.89', $item->unit_value);
        $this->assertSame('0.10', $item->book_value);
    }

    public function test_the_movements_of_a_deleted_item_go_with_it(): void
    {
        $item = $this->anItem();
        InventoryMovementModel::query()->create([
            'item_id' => $item->id,
            'type' => 'acquired',
            'quantity_delta' => 4,
            'occurred_on' => '2026-01-10',
        ]);

        $item->delete();

        $this->assertSame(0, InventoryMovementModel::query()->count());
    }
}
