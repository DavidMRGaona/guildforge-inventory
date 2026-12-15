<?php

declare(strict_types=1);

namespace Modules\Inventory\Tests\Feature\Filament;

use Filament\Actions\DeleteAction;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Modules\Inventory\Application\Authorization\InventoryPermissions;
use Modules\Inventory\Application\Services\BarcodeLookupInterface;
use Modules\Inventory\Domain\Enums\BarcodeLookupOutcome;
use Modules\Inventory\Domain\ValueObjects\Money;
use Modules\Inventory\Filament\Resources\InventoryItemResource;
use Modules\Inventory\Filament\Resources\InventoryItemResource\Pages\EditInventoryItem;
use Modules\Inventory\Filament\Resources\InventoryItemResource\Pages\ListInventoryItems;
use Modules\Inventory\Filament\Support\ItemTexts;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryItemModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryLocationModel;
use Modules\Inventory\Tests\Support\ActsWithInventoryPermissions;
use Modules\Inventory\Tests\Support\CreatesInventoryItems;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;

/**
 * An item written around the module past the rule (its units worth more than an amount holds)
 * is read as it is: it can be deleted, offered by its barcode, retired, moved and put right by
 * lowering its value or its count; a change that leaves it past the rule is refused on its field,
 * never with an error page
 */
final class ItemPastTheRuleTest extends ModuleTestCase
{
    use ActsWithInventoryPermissions;
    use CreatesInventoryItems;
    use InteractsWithModulePanel;

    protected ?string $moduleName = 'inventory';

    protected bool $autoEnableModule = true;

    private InventoryItemModel $item;

    private InventoryLocationModel $store;

    protected function setUp(): void
    {
        parent::setUp();

        $this->registerOnAdminPanel([InventoryItemResource::class]);
        $this->travelTo('2026-06-15 10:00:00');
        $this->aCategory();
        $this->aLocation();
        $this->store = $this->aLocation('Almacén', 2);
        $this->actingAs($this->userWith(InventoryPermissions::MANAGE));

        $this->item = $this->anItem(['quantity' => 4, 'initial_quantity' => 4, 'unit_value' => '10.00', 'barcode' => '9788445071793']);
        // Four units at the largest unit value a column holds: past what any field accepts
        DB::table('inventory_items')->where('id', $this->item->id)->update(['unit_value' => '9999999999.99']);
    }

    public function test_it_is_deleted(): void
    {
        Livewire::test(ListInventoryItems::class)
            ->callAction(TestAction::make(DeleteAction::class)->table($this->item), data: ['confirmation' => true])
            ->assertHasNoFormErrors();

        $this->assertModelMissing($this->item);
    }

    public function test_it_is_offered_by_its_barcode(): void
    {
        Http::fake();

        $result = app(BarcodeLookupInterface::class)->lookUp('9788445071793', 'actor');

        $this->assertSame(BarcodeLookupOutcome::ExistingItem, $result->outcome);
        $this->assertSame($this->item->id, $result->item?->id);
    }

    public function test_it_is_retired(): void
    {
        Livewire::test(ListInventoryItems::class)
            ->callAction(TestAction::make('retire')->table($this->item), data: ['units' => 1, 'reason' => 'broken'])
            ->assertHasNoFormErrors();

        $this->assertSame(3, $this->item->refresh()->quantity);
    }

    public function test_it_is_moved(): void
    {
        Livewire::test(ListInventoryItems::class)
            ->callAction(TestAction::make('relocate')->table($this->item), data: ['location_id' => $this->store->id])
            ->assertHasNoFormErrors();

        $this->assertSame($this->store->id, $this->item->refresh()->location_id);
    }

    public function test_it_is_put_right_by_lowering_its_value(): void
    {
        Livewire::test(EditInventoryItem::class, ['record' => $this->item->getKey()])
            ->fillForm(['unit_value' => Money::largestFitting(4)->toDecimal()])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(Money::largestFitting(4)->toDecimal(), $this->item->refresh()->unit_value);
    }

    public function test_a_correction_that_leaves_it_past_the_rule_is_refused_on_its_field(): void
    {
        $page = Livewire::test(EditInventoryItem::class, ['record' => $this->item->getKey()])
            ->fillForm(['name' => 'Otro nombre'])
            ->call('save')
            ->assertHasFormErrors(['unit_value']);

        $this->assertContains(ItemTexts::unitValueTooHigh(4), $page->errors()->get('data.unit_value'));
        $this->assertSame('9999999999.99', $this->item->refresh()->unit_value);
    }

    public function test_it_is_put_right_by_lowering_its_count(): void
    {
        Livewire::test(ListInventoryItems::class)
            ->callAction(TestAction::make('adjustCount')->table($this->item), data: ['quantity' => 1, 'note' => 'Recuento'])
            ->assertHasNoFormErrors();

        $this->assertSame(1, $this->item->refresh()->quantity);
    }

    public function test_a_count_that_leaves_it_past_the_rule_is_refused_on_its_field(): void
    {
        Livewire::test(ListInventoryItems::class)
            ->callAction(TestAction::make('adjustCount')->table($this->item), data: ['quantity' => 2, 'note' => 'Recuento'])
            ->assertHasFormErrors(['quantity']);

        $this->assertSame(4, $this->item->refresh()->quantity);
    }

    public function test_a_unit_value_that_cannot_be_read_never_breaks_the_list_nor_the_count_dialog(): void
    {
        DB::table('inventory_items')->where('id', $this->item->id)->update(['unit_value' => '-5.00']);

        Livewire::test(ListInventoryItems::class)
            ->assertOk()
            ->assertCanSeeTableRecords([$this->item])
            ->assertSee('Importe no válido');

        // The dialog's rule lets it through; the service cannot read the item and refuses with a notice
        Livewire::test(ListInventoryItems::class)
            ->callAction(TestAction::make('adjustCount')->table($this->item), data: ['quantity' => 2, 'note' => 'Recuento'])
            ->assertHasNoFormErrors()
            ->assertNotified(InventoryItemResource::text('movements.refusals.not_saved'));

        $this->assertSame(4, $this->item->refresh()->quantity);
    }

    public function test_the_list_shows_it(): void
    {
        Livewire::test(ListInventoryItems::class)
            ->assertOk()
            ->assertCanSeeTableRecords([$this->item]);
    }
}
