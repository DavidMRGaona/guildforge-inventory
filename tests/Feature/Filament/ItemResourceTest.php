<?php

declare(strict_types=1);

namespace Modules\Inventory\Tests\Feature\Filament;

use App\Application\Media\Services\MediaFileReleaserInterface;
use App\Filament\Support\PanelNavigationGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;
use Modules\Inventory\Application\Authorization\InventoryPermissions;
use Modules\Inventory\Filament\Resources\InventoryItemResource;
use Modules\Inventory\Filament\Resources\InventoryItemResource\Pages\CreateInventoryItem;
use Modules\Inventory\Filament\Resources\InventoryItemResource\Pages\EditInventoryItem;
use Modules\Inventory\Filament\Resources\InventoryItemResource\Pages\ListInventoryItems;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryCategoryModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryItemModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryLocationModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryMovementModel;
use Modules\Inventory\Tests\Support\ActsWithInventoryPermissions;
use Modules\Inventory\Tests\Support\CreatesInventoryItems;
use Modules\Inventory\Tests\Support\RecordingMediaFileReleaser;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;

/**
 * «Asociación → Inventario»: items seen with `inventory.view_any` and written with
 * `inventory.manage`, always through the service, so every change leaves its movement.
 */
final class ItemResourceTest extends ModuleTestCase
{
    use ActsWithInventoryPermissions;
    use CreatesInventoryItems;
    use InteractsWithModulePanel;

    protected ?string $moduleName = 'inventory';

    protected bool $autoEnableModule = true;

    private InventoryCategoryModel $category;

    private InventoryLocationModel $location;

    protected function setUp(): void
    {
        parent::setUp();

        $this->registerOnAdminPanel([InventoryItemResource::class]);
        $this->travelTo('2026-06-15 10:00:00');
        $this->category = $this->aCategory();
        $this->location = $this->aLocation();
        $this->actingAs($this->userWith(InventoryPermissions::MANAGE));
    }

    public function test_it_sits_in_the_association_group_in_its_own_slot(): void
    {
        $this->assertSame(PanelNavigationGroup::Association->getLabel(), InventoryItemResource::getNavigationGroup());
        $this->assertSame(20, InventoryItemResource::getNavigationSort());
        $this->assertSame('Inventario', InventoryItemResource::getNavigationLabel());
        $this->assertSame('bien', InventoryItemResource::getModelLabel());
        $this->assertSame('bienes', InventoryItemResource::getPluralModelLabel());
        $this->assertSame('inventario', InventoryItemResource::getSlug());
    }

    public function test_without_permissions_the_items_stay_out_of_reach(): void
    {
        $item = $this->anItem();
        $this->actingAs($this->userWith());

        $this->assertFalse(InventoryItemResource::canViewAny());
        $this->assertFalse(InventoryItemResource::canEdit($item));
        Livewire::test(ListInventoryItems::class)->assertForbidden();
    }

    public function test_closing_the_inventory_alone_gives_no_access_to_the_items(): void
    {
        $this->actingAs($this->userWith(InventoryPermissions::CLOSE));

        $this->assertFalse(InventoryItemResource::canViewAny());
        $this->assertFalse(InventoryItemResource::canCreate());
    }

    public function test_seeing_the_inventory_lists_the_items_without_changing_anything(): void
    {
        $item = $this->anItem();
        $this->actingAs($this->userWith(InventoryPermissions::VIEW_ANY));

        $this->assertTrue(InventoryItemResource::canViewAny());
        $this->assertFalse(InventoryItemResource::canCreate());
        $this->assertFalse(InventoryItemResource::canEdit($item));
        $this->assertFalse(InventoryItemResource::canDelete($item));
        $this->assertFalse(InventoryItemResource::canDeleteAny());

        Livewire::test(ListInventoryItems::class)
            ->assertOk()
            ->assertCanSeeTableRecords([$item])
            ->assertTableActionHidden('edit', $item)
            ->assertTableActionHidden('delete', $item);
        Livewire::test(CreateInventoryItem::class)->assertForbidden();
        Livewire::test(EditInventoryItem::class, ['record' => $item->getKey()])->assertForbidden();

        try {
            Livewire::test(ListInventoryItems::class)
                ->callAction(TestAction::make(DeleteAction::class)->table($item), data: ['confirmation' => true]);
        } catch (\Throwable) {
            // Refused either way
        }

        $this->assertModelExists($item);
    }

    public function test_managing_the_inventory_does_everything(): void
    {
        $item = $this->anItem();

        $this->assertTrue(InventoryItemResource::canViewAny());
        $this->assertTrue(InventoryItemResource::canCreate());
        $this->assertTrue(InventoryItemResource::canEdit($item));
        $this->assertTrue(InventoryItemResource::canDelete($item));
        $this->assertFalse(InventoryItemResource::canDeleteAny());
    }

    public function test_adding_an_item_records_its_acquisition(): void
    {
        Livewire::test(CreateInventoryItem::class)
            ->fillForm([
                'name' => ' Mesa plegable ',
                'category_id' => $this->category->id,
                'location_id' => $this->location->id,
                'initial_quantity' => 3,
                'condition' => 'good',
                'acquisition_type' => 'donation',
                'acquired_on' => '2026-02-01',
                'unit_value' => '45.5',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $item = InventoryItemModel::query()->sole();
        $this->assertSame('Mesa plegable', $item->name);
        $this->assertSame(3, $item->quantity);
        $this->assertSame(3, $item->initial_quantity);
        $this->assertSame('45.50', $item->unit_value);
        $this->assertSame('donation', $item->acquisition_type);
        $this->assertSame(auth()->id(), $item->created_by);

        $movement = InventoryMovementModel::query()->sole();
        $this->assertSame('acquired', $movement->type);
        $this->assertSame(3, $movement->quantity_delta);
        $this->assertSame('2026-02-01', $movement->occurred_on->format('Y-m-d'));
        $this->assertSame(auth()->id(), $movement->actor_id);
    }

    public function test_date_and_value_may_stay_unknown(): void
    {
        Livewire::test(CreateInventoryItem::class)
            ->fillForm([
                'name' => 'Dados antiguos',
                'category_id' => $this->category->id,
                'location_id' => $this->location->id,
                'initial_quantity' => 1,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $item = InventoryItemModel::query()->sole();
        $this->assertNull($item->acquired_on);
        $this->assertNull($item->unit_value);
        $this->assertSame('2026-06-15', InventoryMovementModel::query()->sole()->occurred_on->format('Y-m-d'));
    }

    public function test_a_future_acquisition_date_is_refused(): void
    {
        Livewire::test(CreateInventoryItem::class)
            ->fillForm([
                'name' => 'Mesa',
                'category_id' => $this->category->id,
                'location_id' => $this->location->id,
                'initial_quantity' => 1,
                'acquired_on' => '2026-06-16',
            ])
            ->call('create')
            ->assertHasFormErrors(['acquired_on']);

        $this->assertSame(0, InventoryItemModel::query()->count());
    }

    public function test_amounts_are_never_negative_nor_with_more_than_two_decimals(): void
    {
        foreach (['-1', '1.005'] as $amount) {
            Livewire::test(CreateInventoryItem::class)
                ->fillForm([
                    'name' => 'Mesa',
                    'category_id' => $this->category->id,
                    'location_id' => $this->location->id,
                    'initial_quantity' => 1,
                    'unit_value' => $amount,
                    'book_value' => $amount,
                ])
                ->call('create')
                ->assertHasFormErrors(['unit_value', 'book_value']);
        }

        $this->assertSame(0, InventoryItemModel::query()->count());
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function malformedAmounts(): array
    {
        $cases = [];

        foreach (['unit_value', 'book_value'] as $field) {
            foreach (['.5', '5.', '+5', '-0', '-0.00'] as $amount) {
                $cases[$field.' '.$amount] = [$field, $amount];
            }
        }

        return $cases;
    }

    /**
     * A number the browser takes but no amount of euros: refused on the field, as Money would
     */
    #[DataProvider('malformedAmounts')]
    public function test_an_amount_written_any_other_way_is_refused_on_its_field_when_adding(string $field, string $amount): void
    {
        Livewire::test(CreateInventoryItem::class)
            ->fillForm([
                'name' => 'Mesa',
                'category_id' => $this->category->id,
                'location_id' => $this->location->id,
                'initial_quantity' => 1,
                $field => $amount,
            ])
            ->call('create')
            ->assertHasFormErrors([$field]);

        $this->assertSame(0, InventoryItemModel::query()->count());
    }

    #[DataProvider('malformedAmounts')]
    public function test_an_amount_written_any_other_way_is_refused_on_its_field_when_editing(string $field, string $amount): void
    {
        $item = $this->anItem(['unit_value' => '10.00', 'book_value' => '8.00']);

        Livewire::test(EditInventoryItem::class, ['record' => $item->getKey()])
            ->fillForm([$field => $amount])
            ->call('save')
            ->assertHasFormErrors([$field]);

        $item->refresh();
        $this->assertSame('10.00', $item->unit_value);
        $this->assertSame('8.00', $item->book_value);
        $this->assertSame(0, InventoryMovementModel::query()->count());
    }

    public function test_at_least_one_unit_is_added(): void
    {
        Livewire::test(CreateInventoryItem::class)
            ->fillForm([
                'name' => 'Mesa',
                'category_id' => $this->category->id,
                'location_id' => $this->location->id,
                'initial_quantity' => 0,
            ])
            ->call('create')
            ->assertHasFormErrors(['initial_quantity']);

        $this->assertSame(0, InventoryItemModel::query()->count());
    }

    public function test_editing_records_the_correction(): void
    {
        $item = $this->anItem(['unit_value' => '10.00']);

        Livewire::test(EditInventoryItem::class, ['record' => $item->getKey()])
            ->assertSchemaStateSet(['name' => 'Sillas plegables', 'unit_value' => '10.00'])
            ->fillForm(['name' => 'Sillas de tijera', 'condition' => 'worn'])
            ->call('save')
            ->assertHasNoFormErrors();

        $movement = InventoryMovementModel::query()->sole();
        $this->assertSame('corrected', $movement->type);
        $this->assertSame([
            'name' => ['from' => 'Sillas plegables', 'to' => 'Sillas de tijera'],
            'condition' => ['from' => 'good', 'to' => 'worn'],
        ], $movement->changes);
    }

    public function test_saving_an_untouched_item_records_nothing(): void
    {
        $item = $this->anItem(['unit_value' => '10.00', 'acquired_on' => '2025-01-01', 'description' => 'Diez sillas']);

        Livewire::test(EditInventoryItem::class, ['record' => $item->getKey()])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(0, InventoryMovementModel::query()->count());
    }

    public function test_a_quantity_or_location_forged_on_the_edit_page_is_ignored(): void
    {
        $item = $this->anItem(['quantity' => 3, 'initial_quantity' => 5]);
        $other = $this->aLocation('Almacén', 2);

        Livewire::test(EditInventoryItem::class, ['record' => $item->getKey()])
            ->set('data.quantity', 99)
            ->set('data.initial_quantity', 99)
            ->set('data.location_id', $other->id)
            ->set('data.name', 'Sillas viejas')
            ->call('save')
            ->assertHasNoFormErrors();

        $item->refresh();
        $this->assertSame('Sillas viejas', $item->name);
        $this->assertSame(3, $item->quantity);
        $this->assertSame(5, $item->initial_quantity);
        $this->assertSame($this->location->id, $item->location_id);
        $this->assertSame(['name'], array_keys(InventoryMovementModel::query()->sole()->changes ?? []));
    }

    public function test_the_list_shows_items_in_force_by_default(): void
    {
        $inForce = $this->anItem(['name' => 'Sillas', 'quantity' => 2]);
        $retired = $this->anItem(['name' => 'Mesa rota', 'quantity' => 0]);

        Livewire::test(ListInventoryItems::class)
            ->assertCanSeeTableRecords([$inForce])
            ->assertCanNotSeeTableRecords([$retired])
            ->filterTable('status', 'retired')
            ->assertCanSeeTableRecords([$retired])
            ->assertCanNotSeeTableRecords([$inForce])
            ->filterTable('status', 'all')
            ->assertCanSeeTableRecords([$inForce, $retired]);
    }

    public function test_items_missing_a_value_or_a_date_can_be_found(): void
    {
        $complete = $this->anItem(['name' => 'Sillas', 'unit_value' => '5', 'acquired_on' => '2025-01-01']);
        $unvalued = $this->anItem(['name' => 'Mesa', 'acquired_on' => '2025-01-01']);
        $undated = $this->anItem(['name' => 'Dados', 'unit_value' => '1']);

        Livewire::test(ListInventoryItems::class)
            ->filterTable('missing', 'value')
            ->assertCanSeeTableRecords([$unvalued])
            ->assertCanNotSeeTableRecords([$complete, $undated])
            ->filterTable('missing', 'date')
            ->assertCanSeeTableRecords([$undated])
            ->assertCanNotSeeTableRecords([$complete, $unvalued]);
    }

    public function test_the_totals_follow_the_filter_and_never_count_an_unvalued_item_as_zero(): void
    {
        $this->anItem(['name' => 'Sillas', 'quantity' => 4, 'unit_value' => '12.50']);
        $this->anItem(['name' => 'Mesa', 'quantity' => 1, 'unit_value' => '1200']);
        $this->anItem(['name' => 'Dados', 'quantity' => 10]);
        $this->anItem(['name' => 'Lámpara rota', 'quantity' => 0, 'unit_value' => '30']);

        Livewire::test(ListInventoryItems::class)
            ->assertSee('3 bienes · 15 unidades · Valor: 1.250,00 € · 1 sin valorar')
            ->filterTable('missing', 'value')
            ->assertSee('1 bien · 10 unidades · 1 sin valorar')
            ->assertDontSee('0,00 €');
    }

    public function test_the_totals_follow_the_search(): void
    {
        $this->anItem(['name' => 'Sillas', 'quantity' => 4, 'unit_value' => '12.50']);
        $this->anItem(['name' => 'Mesa grande', 'quantity' => 1, 'unit_value' => '1200']);
        $this->anItem(['name' => 'Mesa pequeña', 'quantity' => 2]);

        Livewire::test(ListInventoryItems::class)
            ->assertSee('3 bienes · 7 unidades · Valor: 1.250,00 € · 1 sin valorar')
            ->searchTable('Mesa')
            ->assertSee('2 bienes · 3 unidades · Valor: 1.200,00 € · 1 sin valorar')
            ->searchTable('Sillas')
            ->assertSee('1 bien · 4 unidades · Valor: 50,00 €')
            ->assertDontSee('sin valorar');
    }

    public function test_an_unvalued_item_reads_as_such_in_the_list(): void
    {
        $this->anItem(['name' => 'Dados', 'quantity' => 10]);
        $this->anItem(['name' => 'Sillas', 'quantity' => 4, 'unit_value' => '12.50']);

        Livewire::test(ListInventoryItems::class)
            ->assertSee('Sin valorar')
            ->assertSee('50,00 €');
    }

    public function test_deleting_needs_the_confirmation_box_and_releases_the_photo(): void
    {
        $releaser = new RecordingMediaFileReleaser;
        $this->app->instance(MediaFileReleaserInterface::class, $releaser);
        $item = $this->anItem(['image_public_id' => 'inventory/items/2026/06/a.jpg']);
        InventoryMovementModel::query()->create(['item_id' => $item->id, 'type' => 'acquired', 'quantity_delta' => 4, 'occurred_on' => '2026-06-01']);

        Livewire::test(ListInventoryItems::class)
            ->callAction(TestAction::make(DeleteAction::class)->table($item), data: ['confirmation' => false])
            ->assertHasFormErrors(['confirmation' => 'accepted']);

        $this->assertModelExists($item);

        Livewire::test(ListInventoryItems::class)
            ->callAction(TestAction::make(DeleteAction::class)->table($item), data: ['confirmation' => true])
            ->assertHasNoFormErrors();

        $this->assertModelMissing($item);
        $this->assertSame(0, InventoryMovementModel::query()->count());
        $this->assertSame(['inventory/items/2026/06/a.jpg'], $releaser->released);
    }

    public function test_deleting_from_the_edit_page_needs_the_confirmation_box_too(): void
    {
        $item = $this->anItem();

        Livewire::test(EditInventoryItem::class, ['record' => $item->getKey()])
            ->callAction(DeleteAction::class, data: ['confirmation' => false])
            ->assertHasFormErrors(['confirmation' => 'accepted']);

        $this->assertModelExists($item);

        Livewire::test(EditInventoryItem::class, ['record' => $item->getKey()])
            ->callAction(DeleteAction::class, data: ['confirmation' => true]);

        $this->assertModelMissing($item);
    }
}
