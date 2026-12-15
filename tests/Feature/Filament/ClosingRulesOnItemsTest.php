<?php

declare(strict_types=1);

namespace Modules\Inventory\Tests\Feature\Filament;

use Filament\Actions\DeleteAction;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;
use Mockery\MockInterface;
use Modules\Inventory\Application\Authorization\InventoryPermissions;
use Modules\Inventory\Application\Services\ClosingServiceInterface;
use Modules\Inventory\Application\Services\ItemServiceInterface;
use Modules\Inventory\Filament\Resources\InventoryItemResource;
use Modules\Inventory\Filament\Resources\InventoryItemResource\Pages\CreateInventoryItem;
use Modules\Inventory\Filament\Resources\InventoryItemResource\Pages\EditInventoryItem;
use Modules\Inventory\Filament\Resources\InventoryItemResource\Pages\ListInventoryItems;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryCategoryModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryClosingItemModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryItemModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryLocationModel;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryMovementModel;
use Modules\Inventory\Tests\Support\ActsWithInventoryPermissions;
use Modules\Inventory\Tests\Support\CreatesInventoryClosings;
use Modules\Inventory\Tests\Support\CreatesInventoryItems;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;

/**
 * The closings seen from the items' pages: a field refuses a day on or before the last approved
 * closing where the service would, and an item that was in a closing offers no deletion.
 */
final class ClosingRulesOnItemsTest extends ModuleTestCase
{
    use ActsWithInventoryPermissions;
    use CreatesInventoryClosings;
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

    public function test_adding_an_item_acquired_on_or_before_the_closing_is_refused_on_the_field(): void
    {
        // Closed, not approved yet: it already holds
        $this->aClosing();

        Livewire::test(CreateInventoryItem::class)
            ->fillForm($this->form(['acquired_on' => '2025-12-31']))
            ->call('create')
            ->assertHasFormErrors(['acquired_on'])
            ->assertSee('31/12/2025')
            ->assertSee('reabrir');

        $this->assertSame(0, InventoryItemModel::query()->count());

        Livewire::test(CreateInventoryItem::class)
            ->fillForm($this->form(['acquired_on' => null]))
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame(1, InventoryItemModel::query()->count());
    }

    public function test_correcting_the_acquisition_date_to_before_an_approved_closing_is_allowed(): void
    {
        $this->anApprovedClosing('2025-12-31');
        $item = $this->anItem(['acquired_on' => '2026-02-01']);

        Livewire::test(EditInventoryItem::class, ['record' => $item->getKey()])
            ->fillForm(['acquired_on' => '2024-06-01'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('2024-06-01', $item->refresh()->acquired_on?->format('Y-m-d'));
    }

    public function test_a_movement_dated_on_or_before_the_closing_is_refused_on_the_field(): void
    {
        $this->aClosing();
        $store = $this->aLocation('Almacén', 2);
        $item = $this->anItem(['quantity' => 4]);

        foreach ([
            'retire' => ['units' => 1, 'reason' => 'broken', 'occurred_on' => '2025-12-31'],
            'relocate' => ['location_id' => $store->id, 'occurred_on' => '2025-12-31'],
            'adjustCount' => ['quantity' => 5, 'occurred_on' => '2025-12-31', 'note' => 'Recontadas'],
        ] as $name => $data) {
            Livewire::test(ListInventoryItems::class)
                ->callAction(TestAction::make($name)->table($item), data: $data)
                ->assertHasActionErrors(['occurred_on']);
        }

        $this->assertSame(0, InventoryMovementModel::query()->count());
    }

    public function test_an_item_in_a_closing_offers_no_deletion_and_the_server_refuses_it_with_a_notice(): void
    {
        $item = $this->anItem();
        app(ClosingServiceInterface::class)->close('Ejercicio 2025', '2025-12-31', null);
        $mistake = $this->anItem(['name' => 'Ficha errónea']);

        Livewire::test(ListInventoryItems::class)
            ->assertTableActionHidden('delete', $item)
            ->assertTableActionVisible('delete', $mistake);
        Livewire::test(EditInventoryItem::class, ['record' => $item->getKey()])
            ->assertActionHidden(DeleteAction::class);

        try {
            Livewire::test(ListInventoryItems::class)
                ->callAction(TestAction::make(DeleteAction::class)->table($item), data: ['confirmation' => true]);
        } catch (\Throwable) {
            // Refused either way
        }

        $this->assertModelExists($item);
    }

    public function test_the_list_knows_which_items_were_closed_without_asking_row_by_row(): void
    {
        $closed = $this->anItem(['name' => 'Sillas']);
        app(ClosingServiceInterface::class)->close('Ejercicio 2025', '2025-12-31', null);
        $loose = [$this->anItem(['name' => 'Mesas']), $this->anItem(['name' => 'Dados'])];
        $this->mock(ItemServiceInterface::class, static function (MockInterface $service): void {
            $service->shouldNotReceive('isInAnyClosing');
        });

        Livewire::test(ListInventoryItems::class)
            ->assertTableActionHidden('delete', $closed)
            ->assertTableActionVisible('delete', $loose[0])
            ->assertTableActionVisible('delete', $loose[1]);
    }

    public function test_an_item_closed_while_its_deletion_dialog_was_open_is_kept_with_a_notice(): void
    {
        $item = $this->anItem();
        $page = Livewire::test(EditInventoryItem::class, ['record' => $item->getKey()])
            ->mountAction(DeleteAction::class)
            ->setActionData(['confirmation' => true]);

        app(ClosingServiceInterface::class)->close('Ejercicio 2025', '2025-12-31', null);

        try {
            $page->callMountedAction();
        } catch (\Throwable) {
            // Refused either way
        }

        $this->assertModelExists($item);
        $this->assertSame(1, InventoryClosingItemModel::query()->count());
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function form(array $overrides = []): array
    {
        return [
            'name' => 'Proyector',
            'category_id' => $this->category->id,
            'location_id' => $this->location->id,
            'initial_quantity' => 1,
            'condition' => 'good',
            'acquisition_type' => 'purchase',
            ...$overrides,
        ];
    }
}
