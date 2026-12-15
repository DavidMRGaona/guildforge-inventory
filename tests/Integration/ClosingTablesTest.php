<?php

declare(strict_types=1);

namespace Modules\Inventory\Tests\Integration;

use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryClosingItemModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryClosingModel;
use Modules\Inventory\Tests\Support\CreatesInventoryClosings;
use Modules\Inventory\Tests\Support\CreatesInventoryItems;
use Tests\Support\Modules\ModuleTestCase;

/**
 * The closings and their copies as stored: the copy keeps names as text, not links, so it reads
 * the same whatever happens to the items, the catalogues or the accounts afterwards.
 */
final class ClosingTablesTest extends ModuleTestCase
{
    use CreatesInventoryClosings;
    use CreatesInventoryItems;

    protected ?string $moduleName = 'inventory';

    protected bool $autoEnableModule = true;

    public function test_both_tables_hold_every_field_of_the_design(): void
    {
        $this->assertTrue(Schema::hasColumns('inventory_closings', [
            'id', 'label', 'closed_on', 'status', 'approved_on', 'approval_reference', 'closed_by', 'approved_by',
            'items_count', 'units_count', 'total_value_cents', 'unvalued_count', 'created_at', 'updated_at',
        ]));
        $this->assertTrue(Schema::hasColumns('inventory_closing_items', [
            'id', 'closing_id', 'item_id', 'name', 'description', 'category_name', 'location_name', 'quantity',
            'condition', 'acquisition_type', 'acquired_on', 'unit_value', 'total_value_cents', 'voucher_reference',
            'book_value', 'encumbrances',
        ]));
    }

    public function test_labels_are_unique(): void
    {
        $this->anApprovedClosing('2024-12-31', ['label' => 'Ejercicio']);

        $this->expectException(QueryException::class);

        DB::transaction(fn () => $this->anApprovedClosing('2025-12-31', ['label' => 'Ejercicio']));
    }

    public function test_only_one_closing_waits_for_approval_even_written_straight_to_the_table(): void
    {
        $this->aClosing(['label' => 'Uno']);

        $this->expectException(QueryException::class);

        DB::transaction(fn () => $this->aClosing(['label' => 'Dos', 'closed_on' => '2026-01-31']));
    }

    public function test_any_number_of_approved_closings_are_kept(): void
    {
        $this->anApprovedClosing('2023-12-31');
        $this->anApprovedClosing('2024-12-31');
        $this->aClosing(['label' => 'Ejercicio 2025']);

        $this->assertSame(3, InventoryClosingModel::query()->count());
    }

    public function test_the_copy_goes_with_its_closing_and_outlives_the_item_and_the_accounts(): void
    {
        $account = UserModel::factory()->create();
        $item = $this->anItem();
        $closing = $this->anApprovedClosing('2025-12-31', ['closed_by' => $account->id, 'approved_by' => $account->id]);
        $copy = InventoryClosingItemModel::query()->create([
            'closing_id' => $closing->id,
            'item_id' => $item->id,
            'name' => 'Sillas',
            'category_name' => 'Mobiliario',
            'location_name' => 'Local',
            'quantity' => 4,
            'condition' => 'good',
            'acquisition_type' => 'purchase',
        ]);

        DB::table('inventory_items')->where('id', $item->id)->delete();
        $account->forceDelete();

        $this->assertNull($copy->refresh()->item_id);
        $closing->refresh();
        $this->assertNull($closing->closed_by);
        $this->assertNull($closing->approved_by);

        DB::table('inventory_closings')->where('id', $closing->id)->delete();
        $this->assertModelMissing($copy);
    }
}
