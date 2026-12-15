<?php

declare(strict_types=1);

namespace Modules\Inventory\Tests\Integration;

use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use InvalidArgumentException;
use Modules\Inventory\Application\DTOs\ApprovalDTO;
use Modules\Inventory\Application\DTOs\RelocationDTO;
use Modules\Inventory\Application\DTOs\RetirementDTO;
use Modules\Inventory\Application\Services\ClosingServiceInterface;
use Modules\Inventory\Application\Services\ItemServiceInterface;
use Modules\Inventory\Domain\Enums\ClosingRefusal;
use Modules\Inventory\Domain\Exceptions\ClosingNotFoundException;
use Modules\Inventory\Domain\Exceptions\ClosingRefusedException;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryCategoryModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryClosingItemModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryClosingModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryItemModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryMovementModel;
use Modules\Inventory\Tests\Support\CreatesInventoryClosings;
use Modules\Inventory\Tests\Support\CreatesInventoryItems;
use Tests\Support\Modules\ModuleTestCase;

/**
 * Closing the inventory: a frozen copy of the items in force on a day, with their quantity and
 * location as they were then, which never changes afterwards; one unapproved closing at a time,
 * each after the last approved one, and an approved one is final.
 */
final class ClosingServiceTest extends ModuleTestCase
{
    use CreatesInventoryClosings;
    use CreatesInventoryItems;

    protected ?string $moduleName = 'inventory';

    protected bool $autoEnableModule = true;

    private InventoryCategoryModel $category;

    private UserModel $actor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-06-15 10:00:00');
        $this->category = $this->aCategory();
        $this->aLocation();
        $this->actor = UserModel::factory()->create();
    }

    public function test_closing_copies_the_items_in_force_with_the_totals_of_the_valued_ones(): void
    {
        $chairs = $this->anItem([
            'name' => 'Sillas plegables',
            'description' => 'Grises',
            'quantity' => 4,
            'unit_value' => '10.00',
            'acquired_on' => '2025-03-01',
            'voucher_reference' => 'F-12',
            'book_value' => '30.00',
            'encumbrances' => 'Ninguna',
        ]);
        $this->anItem(['name' => 'Mesas', 'quantity' => 2, 'unit_value' => '25.50']);
        $this->anItem(['name' => 'Dados', 'quantity' => 3, 'acquisition_type' => 'donation', 'condition' => 'worn']);

        $closing = $this->service()->close(' Ejercicio 2025 ', '2025-12-31', $this->actor->id);

        $stored = InventoryClosingModel::query()->sole();
        $this->assertSame($closing->id, $stored->id);
        $this->assertSame('Ejercicio 2025', $stored->label);
        $this->assertSame('2025-12-31', $stored->closed_on->format('Y-m-d'));
        $this->assertSame('closed', $stored->status);
        $this->assertNull($stored->approved_on);
        $this->assertSame($this->actor->id, $stored->closed_by);
        $this->assertSame(3, $stored->items_count);
        $this->assertSame(9, $stored->units_count);
        // 4 × 10,00 + 2 × 25,50: the unvalued dice never count as 0 €
        $this->assertSame(9100, $stored->total_value_cents);
        $this->assertSame(1, $stored->unvalued_count);

        $copy = InventoryClosingItemModel::query()->where('item_id', $chairs->id)->sole();
        $this->assertSame($stored->id, $copy->closing_id);
        $this->assertSame('Sillas plegables', $copy->name);
        $this->assertSame('Grises', $copy->description);
        $this->assertSame('Mobiliario', $copy->category_name);
        $this->assertSame('Local', $copy->location_name);
        $this->assertSame(4, $copy->quantity);
        $this->assertSame('good', $copy->condition);
        $this->assertSame('purchase', $copy->acquisition_type);
        $this->assertSame('2025-03-01', $copy->acquired_on?->format('Y-m-d'));
        $this->assertSame('10.00', $copy->unit_value);
        $this->assertSame(4000, $copy->total_value_cents);
        $this->assertSame('F-12', $copy->voucher_reference);
        $this->assertSame('30.00', $copy->book_value);
        $this->assertSame('Ninguna', $copy->encumbrances);

        $dice = InventoryClosingItemModel::query()->where('name', 'Dados')->sole();
        $this->assertNull($dice->unit_value);
        $this->assertNull($dice->total_value_cents);
        $this->assertNull($dice->acquired_on);
        $this->assertSame('worn', $dice->condition);
        $this->assertSame('donation', $dice->acquisition_type);
    }

    public function test_an_item_of_unknown_acquisition_date_enters_every_closing(): void
    {
        $this->anItem(['acquired_on' => null]);

        $this->service()->close('Ejercicio 2019', '2019-12-31', null);

        $this->assertSame(1, InventoryClosingItemModel::query()->count());
    }

    public function test_items_acquired_after_the_date_are_left_out_and_the_preview_names_them(): void
    {
        $this->anItem(['name' => 'Sillas', 'acquired_on' => '2025-12-31']);
        $this->anItem(['name' => 'Proyector', 'acquired_on' => '2026-01-01']);

        $preview = $this->service()->preview('2025-12-31');

        $this->assertSame(1, $preview->items);
        $this->assertSame(['Proyector'], $preview->acquiredLater);

        $this->service()->close('Ejercicio 2025', '2025-12-31', null);

        $this->assertSame(['Sillas'], InventoryClosingItemModel::query()->pluck('name')->all());
    }

    public function test_the_quantity_then_adds_back_the_retirements_and_count_adjustments_after_the_date(): void
    {
        $item = $this->anItem(['name' => 'Sillas', 'quantity' => 1, 'initial_quantity' => 6, 'acquired_on' => '2025-01-10']);
        $this->aMovement($item, 'acquired', '2025-01-10', ['quantity_delta' => 6]);
        $this->aMovement($item, 'retired', '2025-11-01', ['quantity_delta' => -1, 'retirement_reason' => 'broken']);
        $this->aMovement($item, 'retired', '2026-02-01', ['quantity_delta' => -3, 'retirement_reason' => 'lost']);
        $this->aMovement($item, 'count_adjusted', '2026-03-01', ['quantity_delta' => 2, 'note' => 'Aparecieron']);
        $this->aMovement($item, 'retired', '2026-04-01', ['quantity_delta' => -3, 'retirement_reason' => 'sold']);

        $this->service()->close('Ejercicio 2025', '2025-12-31', null);

        // 1 now, + 3 + 3 retired later, − 2 found later
        $this->assertSame(5, InventoryClosingItemModel::query()->sole()->quantity);
        $this->assertSame(5, InventoryClosingModel::query()->sole()->units_count);
    }

    public function test_a_movement_on_the_closing_day_is_part_of_it(): void
    {
        $item = $this->anItem(['quantity' => 1, 'initial_quantity' => 4, 'acquired_on' => '2025-01-10']);
        $this->aMovement($item, 'retired', '2025-12-31', ['quantity_delta' => -3, 'retirement_reason' => 'broken']);

        $this->service()->close('Ejercicio 2025', '2025-12-31', null);

        $this->assertSame(1, InventoryClosingItemModel::query()->sole()->quantity);
    }

    public function test_an_item_retired_before_the_date_is_left_out_and_one_retired_after_it_is_not(): void
    {
        $gone = $this->anItem(['name' => 'Rota antes', 'quantity' => 0, 'initial_quantity' => 2]);
        $this->aMovement($gone, 'retired', '2025-10-01', ['quantity_delta' => -2, 'retirement_reason' => 'broken']);
        $later = $this->anItem(['name' => 'Rota después', 'quantity' => 0, 'initial_quantity' => 2, 'unit_value' => '5.00']);
        $this->aMovement($later, 'retired', '2026-02-01', ['quantity_delta' => -2, 'retirement_reason' => 'broken']);

        $this->service()->close('Ejercicio 2025', '2025-12-31', null);

        $copy = InventoryClosingItemModel::query()->sole();
        $this->assertSame('Rota después', $copy->name);
        $this->assertSame(2, $copy->quantity);
        $this->assertSame(1000, $copy->total_value_cents);
    }

    public function test_acquisitions_and_imports_never_change_the_quantity_then(): void
    {
        // Its acquisition date was corrected after it was added: the movement kept the old day
        $corrected = $this->anItem(['name' => 'Corregida', 'quantity' => 4, 'acquired_on' => '2025-05-01']);
        $this->aMovement($corrected, 'acquired', '2026-01-15', ['quantity_delta' => 4]);
        // Added with no date: its acquisition is dated on the day it was added
        $undated = $this->anItem(['name' => 'Sin fecha', 'quantity' => 2, 'acquired_on' => null]);
        $this->aMovement($undated, 'acquired', '2026-03-01', ['quantity_delta' => 2]);
        $imported = $this->anItem(['name' => 'Importada', 'quantity' => 3, 'acquired_on' => null]);
        $this->aMovement($imported, 'imported', '2026-05-01', ['quantity_delta' => 3]);

        $this->service()->close('Ejercicio 2025', '2025-12-31', null);

        $this->assertSame(
            ['Corregida' => 4, 'Importada' => 3, 'Sin fecha' => 2],
            InventoryClosingItemModel::query()->orderBy('name')->pluck('quantity', 'name')->all(),
        );
    }

    public function test_the_location_then_is_where_the_first_later_relocation_took_it_from(): void
    {
        $store = $this->aLocation('Almacén', 2);
        $item = $this->anItem(['name' => 'Trasladada', 'location_id' => $store->id]);
        $this->aMovement($item, 'relocated', '2025-06-01', ['from_location_name' => 'Sede antigua', 'to_location_name' => 'Local']);
        $this->aMovement($item, 'relocated', '2026-03-01', ['from_location_name' => 'Trastero', 'to_location_name' => 'Almacén']);
        $this->aMovement($item, 'relocated', '2026-01-10', ['from_location_name' => 'Local', 'to_location_name' => 'Trastero']);
        $this->anItem(['name' => 'Quieta', 'location_id' => $store->id]);

        $this->service()->close('Ejercicio 2025', '2025-12-31', null);

        $this->assertSame(
            ['Quieta' => 'Almacén', 'Trasladada' => 'Local'],
            InventoryClosingItemModel::query()->orderBy('name')->pluck('location_name', 'name')->all(),
        );
    }

    public function test_the_preview_counts_what_closing_would_copy_and_writes_nothing(): void
    {
        $item = $this->anItem(['name' => 'Sillas', 'quantity' => 1, 'initial_quantity' => 4, 'unit_value' => '10.00']);
        $this->aMovement($item, 'retired', '2026-02-01', ['quantity_delta' => -3, 'retirement_reason' => 'lost']);
        $moved = $this->anItem(['name' => 'Mesas', 'quantity' => 2]);
        $this->aMovement($moved, 'relocated', '2026-02-01', ['from_location_name' => 'Local', 'to_location_name' => 'Almacén']);
        $corrected = $this->anItem(['name' => 'Corregida', 'quantity' => 2]);
        $this->aMovement($corrected, 'corrected', '2026-02-01', ['changes' => ['name' => ['from' => 'A', 'to' => 'Corregida']]]);
        $this->anItem(['name' => 'Nueva', 'acquired_on' => '2026-01-02']);

        $preview = $this->service()->preview('2025-12-31');

        $this->assertSame(3, $preview->items);
        $this->assertSame(8, $preview->units);
        $this->assertSame(4000, $preview->value?->cents);
        $this->assertSame(2, $preview->unvalued);
        // Only quantities and locations change what the closing copies
        $this->assertSame(['Mesas', 'Sillas'], $preview->laterMovements);
        $this->assertSame(['Nueva'], $preview->acquiredLater);
        $this->assertSame(0, InventoryClosingModel::query()->count());
    }

    public function test_only_one_closing_waits_for_approval_at_a_time(): void
    {
        $this->anItem();
        $this->service()->close('Ejercicio 2025', '2025-12-31', null);

        $this->assertSame(ClosingRefusal::AnotherUnapproved, $this->service()->refusal('Ejercicio 2026', '2026-06-01'));
        $this->assertRefused(ClosingRefusal::AnotherUnapproved, fn () => $this->service()->close('Ejercicio 2026', '2026-06-01', null));
        $this->assertSame(1, InventoryClosingModel::query()->count());
    }

    public function test_a_closing_comes_after_the_last_approved_one(): void
    {
        $this->anApprovedClosing('2025-12-31');

        $this->assertSame(ClosingRefusal::NotAfterApproved, $this->service()->refusal('Otro', '2025-12-31'));
        $this->assertRefused(ClosingRefusal::NotAfterApproved, fn () => $this->service()->close('Otro', '2025-12-31', null));
        $this->assertRefused(ClosingRefusal::NotAfterApproved, fn () => $this->service()->close('Otro', '2025-06-30', null));

        $this->assertNull($this->service()->refusal('Ejercicio 2026', '2026-01-01'));
        $this->service()->close('Ejercicio 2026', '2026-01-01', null);
        $this->assertSame(2, InventoryClosingModel::query()->count());
    }

    public function test_a_closing_is_never_dated_after_today(): void
    {
        $this->assertSame(ClosingRefusal::FutureDate, $this->service()->refusal('Ejercicio 2026', '2026-06-16'));
        $this->assertRefused(ClosingRefusal::FutureDate, fn () => $this->service()->close('Ejercicio 2026', '2026-06-16', null));

        $this->service()->close('Ejercicio 2026', '2026-06-15', null);
        $this->assertSame(1, InventoryClosingModel::query()->count());
    }

    public function test_labels_never_repeat_whatever_their_capitals(): void
    {
        $this->anApprovedClosing('2024-12-31', ['label' => 'Ejercicio 2024']);

        $this->assertSame(ClosingRefusal::LabelTaken, $this->service()->refusal(' ejercicio 2024 ', '2025-12-31'));
        $this->assertRefused(ClosingRefusal::LabelTaken, fn () => $this->service()->close('EJERCICIO 2024', '2025-12-31', null));
        $this->assertSame(1, InventoryClosingModel::query()->count());
    }

    public function test_a_blank_or_too_long_label_is_refused(): void
    {
        foreach (["  \u{00A0} ", str_repeat('a', 101)] as $label) {
            try {
                $this->service()->close($label, '2025-12-31', null);
                $this->fail('A label like that is refused');
            } catch (InvalidArgumentException) {
                // Refused
            }
        }

        $this->assertSame(0, InventoryClosingModel::query()->count());
    }

    public function test_the_copy_never_changes_when_the_items_change_afterwards(): void
    {
        $item = $this->anItem(['name' => 'Sillas', 'quantity' => 4, 'unit_value' => '10.00', 'acquired_on' => '2025-03-01']);
        $store = $this->aLocation('Almacén', 2);
        $this->service()->close('Ejercicio 2025', '2025-12-31', $this->actor->id);
        $before = InventoryClosingItemModel::query()->sole()->getAttributes();

        $items = app(ItemServiceInterface::class);
        $items->update($item->id, $this->details($this->category->id, [
            'name' => 'Sillas de plástico',
            'unitValue' => '99.00',
            'acquiredOn' => '2024-01-01',
            'condition' => 'worn',
        ]), null);
        $items->retire($item->id, new RetirementDTO(1, 'broken', '2026-02-01', null), null);
        $items->relocate($item->id, new RelocationDTO($store->id, '2026-03-01', null), null);
        $this->category->update(['name' => 'Muebles']);

        $this->assertSame($before, InventoryClosingItemModel::query()->sole()->getAttributes());
        $closing = InventoryClosingModel::query()->sole();
        $this->assertSame(4, $closing->units_count);
        $this->assertSame(4000, $closing->total_value_cents);
    }

    public function test_reopening_deletes_the_closing_and_its_copy(): void
    {
        $item = $this->anItem();
        $closing = $this->service()->close('Ejercicio 2025', '2025-12-31', null);

        $this->service()->reopen($closing->id);

        $this->assertSame(0, InventoryClosingModel::query()->count());
        $this->assertSame(0, InventoryClosingItemModel::query()->count());
        $this->assertModelExists($item);
        // And another may be closed now
        $this->service()->close('Ejercicio 2025', '2025-12-31', null);
        $this->assertSame(1, InventoryClosingModel::query()->count());
    }

    public function test_approving_records_the_assembly_and_makes_the_closing_final(): void
    {
        $this->anItem();
        $closing = $this->service()->close('Ejercicio 2025', '2025-12-31', null);

        $this->service()->approve($closing->id, new ApprovalDTO('2026-03-20', ' Acta de la asamblea ordinaria '), $this->actor->id);

        $stored = InventoryClosingModel::query()->sole();
        $this->assertSame('approved', $stored->status);
        $this->assertSame('2026-03-20', $stored->approved_on?->format('Y-m-d'));
        $this->assertSame('Acta de la asamblea ordinaria', $stored->approval_reference);
        $this->assertSame($this->actor->id, $stored->approved_by);

        $this->assertRefused(ClosingRefusal::Approved, fn () => $this->service()->reopen($closing->id));
        $this->assertRefused(ClosingRefusal::Approved, fn () => $this->service()->approve($closing->id, new ApprovalDTO('2026-04-01', 'Otra acta'), null));
        $this->assertSame(1, InventoryClosingItemModel::query()->count());
        $stored->refresh();
        $this->assertSame('2026-03-20', $stored->approved_on?->format('Y-m-d'));
        $this->assertSame('Acta de la asamblea ordinaria', $stored->approval_reference);

        // A new one may be closed now, after it
        $this->assertNull($this->service()->refusal('Ejercicio 2026', '2026-06-15'));
    }

    public function test_the_assembly_approves_on_or_after_the_closing_day_and_never_after_today(): void
    {
        $closing = $this->service()->close('Ejercicio 2025', '2025-12-31', null);

        $this->assertSame(ClosingRefusal::ApprovalBeforeClosing, $this->service()->approvalRefusal($closing->id, '2025-12-30'));
        $this->assertSame(ClosingRefusal::ApprovalInFuture, $this->service()->approvalRefusal($closing->id, '2026-06-16'));
        $this->assertNull($this->service()->approvalRefusal($closing->id, '2025-12-31'));
        $this->assertRefused(ClosingRefusal::ApprovalBeforeClosing, fn () => $this->service()->approve($closing->id, new ApprovalDTO('2025-12-30', 'Acta'), null));
        $this->assertRefused(ClosingRefusal::ApprovalInFuture, fn () => $this->service()->approve($closing->id, new ApprovalDTO('2026-06-16', 'Acta'), null));

        $this->service()->approve($closing->id, new ApprovalDTO('2025-12-31', 'Acta'), null);
        $this->assertSame('approved', InventoryClosingModel::query()->sole()->status);
    }

    public function test_an_approval_names_its_minutes(): void
    {
        $closing = $this->service()->close('Ejercicio 2025', '2025-12-31', null);

        foreach (['   ', str_repeat('a', 201)] as $reference) {
            try {
                $this->service()->approve($closing->id, new ApprovalDTO('2026-03-20', $reference), null);
                $this->fail('An approval needs its minutes named');
            } catch (InvalidArgumentException) {
                // Refused
            }
        }

        $this->assertSame('closed', InventoryClosingModel::query()->sole()->status);
    }

    public function test_an_unknown_closing_is_reported(): void
    {
        $this->expectException(ClosingNotFoundException::class);

        $this->service()->reopen('0196c4a0-0000-7000-8000-000000000000');
    }

    public function test_approving_an_unknown_closing_is_reported(): void
    {
        $this->expectException(ClosingNotFoundException::class);

        $this->service()->approve('0196c4a0-0000-7000-8000-000000000000', new ApprovalDTO('2026-03-20', 'Acta'), null);
    }

    public function test_an_empty_inventory_closes_with_no_items(): void
    {
        $this->service()->close('Ejercicio 2025', '2025-12-31', null);

        $closing = InventoryClosingModel::query()->sole();
        $this->assertSame(0, $closing->items_count);
        $this->assertSame(0, $closing->total_value_cents);
        $this->assertSame(0, InventoryMovementModel::query()->count());
        $this->assertSame(0, InventoryItemModel::query()->count());
    }

    /**
     * @param  callable(): mixed  $call
     */
    private function assertRefused(ClosingRefusal $reason, callable $call): void
    {
        try {
            $call();
            $this->fail('It should be refused: '.$reason->value);
        } catch (ClosingRefusedException $refused) {
            $this->assertSame($reason, $refused->reason);
        }
    }

    private function service(): ClosingServiceInterface
    {
        return app(ClosingServiceInterface::class);
    }
}
