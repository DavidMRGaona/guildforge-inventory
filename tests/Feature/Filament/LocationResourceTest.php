<?php

declare(strict_types=1);

namespace Modules\Inventory\Tests\Feature\Filament;

use App\Filament\Support\PanelNavigationGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;
use Modules\Inventory\Application\Authorization\InventoryPermissions;
use Modules\Inventory\Domain\Repositories\LocationRepositoryInterface;
use Modules\Inventory\Filament\Resources\InventoryLocationResource;
use Modules\Inventory\Filament\Resources\InventoryLocationResource\Pages\CreateInventoryLocation;
use Modules\Inventory\Filament\Resources\InventoryLocationResource\Pages\EditInventoryLocation;
use Modules\Inventory\Filament\Resources\InventoryLocationResource\Pages\ListInventoryLocations;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryLocationModel;
use Modules\Inventory\Tests\Support\ActsWithInventoryPermissions;
use Modules\Inventory\Tests\Support\CreatesInventoryItems;
use Modules\Inventory\Tests\Support\RacingNamesLocationRepository;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;

/**
 * «Catálogos → Ubicaciones de inventario»: where items are kept, with an optional description,
 * listed with `inventory.view_any` and written with `inventory.manage`.
 */
final class LocationResourceTest extends ModuleTestCase
{
    use ActsWithInventoryPermissions;
    use CreatesInventoryItems;
    use InteractsWithModulePanel;

    protected ?string $moduleName = 'inventory';

    protected bool $autoEnableModule = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->registerOnAdminPanel([InventoryLocationResource::class]);
        // Writes with an account holding only `inventory.manage`, never the administrator
        $this->actingAs($this->userWith(InventoryPermissions::MANAGE));
    }

    public function test_it_sits_in_the_catalogues_group_in_its_own_slot(): void
    {
        $this->assertSame(PanelNavigationGroup::Catalogues->getLabel(), InventoryLocationResource::getNavigationGroup());
        $this->assertSame(55, InventoryLocationResource::getNavigationSort());
        $this->assertSame('Ubicaciones de inventario', InventoryLocationResource::getNavigationLabel());
        $this->assertSame('ubicación de inventario', InventoryLocationResource::getModelLabel());
        $this->assertSame('ubicaciones de inventario', InventoryLocationResource::getPluralModelLabel());
        $this->assertSame('ubicaciones-de-inventario', InventoryLocationResource::getSlug());
    }

    public function test_without_permissions_the_locations_stay_out_of_reach(): void
    {
        $location = $this->location('Local');
        $this->actingAs($this->userWith());

        $this->assertFalse(InventoryLocationResource::canViewAny());
        $this->assertFalse(InventoryLocationResource::canCreate());
        $this->assertFalse(InventoryLocationResource::canEdit($location));
        $this->assertFalse(InventoryLocationResource::canDelete($location));
        Livewire::test(ListInventoryLocations::class)->assertForbidden();
    }

    public function test_seeing_the_inventory_lists_the_locations_without_changing_them(): void
    {
        $location = $this->location('Local');
        $this->actingAs($this->userWith(InventoryPermissions::VIEW_ANY));

        $this->assertTrue(InventoryLocationResource::canViewAny());
        $this->assertTrue(InventoryLocationResource::canView($location));
        $this->assertFalse(InventoryLocationResource::canCreate());
        $this->assertFalse(InventoryLocationResource::canEdit($location));
        $this->assertFalse(InventoryLocationResource::canDelete($location));
        $this->assertFalse(InventoryLocationResource::canReorder());

        Livewire::test(ListInventoryLocations::class)
            ->assertOk()
            ->assertCanSeeTableRecords([$location]);
        Livewire::test(CreateInventoryLocation::class)->assertForbidden();
        Livewire::test(EditInventoryLocation::class, ['record' => $location->getKey()])->assertForbidden();
    }

    public function test_managing_the_inventory_writes_the_locations(): void
    {
        $location = $this->location('Local');
        $this->actingAs($this->userWith(InventoryPermissions::MANAGE));

        $this->assertTrue(InventoryLocationResource::canViewAny());
        $this->assertTrue(InventoryLocationResource::canCreate());
        $this->assertTrue(InventoryLocationResource::canEdit($location));
        $this->assertTrue(InventoryLocationResource::canDelete($location));
        $this->assertTrue(InventoryLocationResource::canReorder());
        $this->assertFalse(InventoryLocationResource::canDeleteAny());
    }

    public function test_closing_the_inventory_alone_gives_no_access_to_the_locations(): void
    {
        $this->actingAs($this->userWith(InventoryPermissions::CLOSE));

        $this->assertFalse(InventoryLocationResource::canViewAny());
        $this->assertFalse(InventoryLocationResource::canCreate());
    }

    public function test_a_new_location_is_saved_trimmed_with_its_description_and_goes_last(): void
    {
        $this->location('Local', sort: 2);

        Livewire::test(CreateInventoryLocation::class)
            ->fillForm(['name' => ' Armario ', 'description' => '  Junto a la puerta del almacén  '])
            ->call('create')
            ->assertHasNoFormErrors();

        $location = InventoryLocationModel::query()->where('name', 'Armario')->sole();
        $this->assertSame('Junto a la puerta del almacén', $location->description);
        $this->assertSame(3, $location->sort);
    }

    public function test_a_blank_description_is_stored_as_none(): void
    {
        Livewire::test(CreateInventoryLocation::class)
            ->fillForm(['name' => 'Almacén', 'description' => '   '])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertNull(InventoryLocationModel::query()->where('name', 'Almacén')->sole()->description);
    }

    public function test_a_name_already_taken_is_refused_whatever_its_capitals_and_spaces(): void
    {
        $this->location('Almacén');

        Livewire::test(CreateInventoryLocation::class)
            ->fillForm(['name' => ' ALMACÉN '])
            ->call('create')
            ->assertHasFormErrors(['name']);

        $this->assertSame(1, InventoryLocationModel::query()->count());
    }

    public function test_the_name_and_the_description_have_their_limits(): void
    {
        Livewire::test(CreateInventoryLocation::class)
            ->fillForm(['name' => str_repeat('a', 81), 'description' => str_repeat('b', 501)])
            ->call('create')
            ->assertHasFormErrors(['name' => 'max', 'description' => 'max']);

        $this->assertSame(0, InventoryLocationModel::query()->count());
    }

    public function test_a_location_is_edited(): void
    {
        $location = $this->location('Local');
        $this->location('Armario');

        Livewire::test(EditInventoryLocation::class, ['record' => $location->getKey()])
            ->fillForm(['name' => 'Local social', 'description' => 'Planta baja'])
            ->call('save')
            ->assertHasNoFormErrors();

        $location->refresh();
        $this->assertSame('Local social', $location->name);
        $this->assertSame('Planta baja', $location->description);

        Livewire::test(EditInventoryLocation::class, ['record' => $location->getKey()])
            ->fillForm(['name' => 'armario'])
            ->call('save')
            ->assertHasFormErrors(['name']);

        $this->assertSame('Local social', $location->refresh()->name);
    }

    public function test_deleting_needs_the_confirmation_box(): void
    {
        $location = $this->location('Local');

        Livewire::test(ListInventoryLocations::class)
            ->callAction(TestAction::make(DeleteAction::class)->table($location), data: ['confirmation' => false])
            ->assertHasFormErrors(['confirmation' => 'accepted']);

        $this->assertModelExists($location);

        Livewire::test(ListInventoryLocations::class)
            ->callAction(TestAction::make(DeleteAction::class)->table($location), data: ['confirmation' => true])
            ->assertHasNoFormErrors();

        $this->assertModelMissing($location);
    }

    public function test_the_list_follows_the_chosen_order_and_is_reordered_by_dragging(): void
    {
        $second = $this->location('Armario', sort: 2);
        $first = $this->location('Local', sort: 1);

        $list = Livewire::test(ListInventoryLocations::class)
            ->assertCanSeeTableRecords([$first, $second], inOrder: true);
        $page = $list->instance();
        $this->assertInstanceOf(ListInventoryLocations::class, $page);
        $this->assertTrue($page->getTable()->isReorderable());
        $this->assertSame('sort', $page->getTable()->getReorderColumn());

        $list->call('toggleTableReordering')->call('reorderTable', [$second->getKey(), $first->getKey()]);

        $this->assertSame(1, $second->refresh()->sort);
        $this->assertSame(2, $first->refresh()->sort);
    }

    public function test_a_name_of_unicode_spaces_only_is_refused_when_creating_and_editing(): void
    {
        $existing = $this->location('Almacén');

        Livewire::test(CreateInventoryLocation::class)
            ->fillForm(['name' => "\u{00A0}\u{2003}"])
            ->call('create')
            ->assertHasFormErrors(['name']);

        Livewire::test(EditInventoryLocation::class, ['record' => $existing->getKey()])
            ->fillForm(['name' => "\u{00A0}"])
            ->call('save')
            ->assertHasFormErrors(['name']);

        $this->assertSame(1, InventoryLocationModel::query()->count());
        $this->assertSame('Almacén', $existing->refresh()->name);
    }

    /**
     * The service found the name free, but someone saved it meanwhile: the database refuses the
     * second, and the form says the name is taken. Two names that differ only in capitals saved
     * at the very same moment both get in: an accepted limit of the check
     */
    public function test_a_name_saved_meanwhile_by_someone_else_is_reported_on_the_field(): void
    {
        $this->app->bind(LocationRepositoryInterface::class, RacingNamesLocationRepository::class);
        $taken = $this->location('Almacén');
        $other = $this->location('Armario', sort: 2);

        Livewire::test(CreateInventoryLocation::class)
            ->fillForm(['name' => 'Almacén'])
            ->call('create')
            ->assertHasFormErrors(['name']);

        Livewire::test(EditInventoryLocation::class, ['record' => $other->getKey()])
            ->fillForm(['name' => 'Almacén'])
            ->call('save')
            ->assertHasFormErrors(['name']);

        $this->assertSame(2, InventoryLocationModel::query()->count());
        $this->assertSame('Almacén', $taken->refresh()->name);
        $this->assertSame('Armario', $other->refresh()->name);
    }

    public function test_someone_who_only_sees_the_locations_cannot_reorder_or_delete_them(): void
    {
        $first = $this->location('Almacén', sort: 1);
        $second = $this->location('Armario', sort: 2);
        $this->actingAs($this->userWith(InventoryPermissions::VIEW_ANY));

        $list = Livewire::test(ListInventoryLocations::class);
        $page = $list->instance();
        $this->assertInstanceOf(ListInventoryLocations::class, $page);
        $this->assertFalse($page->getTable()->isReorderable());

        try {
            $list->call('reorderTable', [$second->getKey(), $first->getKey()]);
        } catch (\Throwable) {
            // Refused either way
        }

        try {
            Livewire::test(ListInventoryLocations::class)
                ->callAction(TestAction::make(DeleteAction::class)->table($first), data: ['confirmation' => true]);
        } catch (\Throwable) {
            // Refused either way
        }

        $this->assertSame(1, $first->refresh()->sort);
        $this->assertSame(2, $second->refresh()->sort);
        $this->assertModelExists($first);
    }

    public function test_a_searched_list_cannot_be_reordered(): void
    {
        $this->location('Local');

        $page = Livewire::test(ListInventoryLocations::class)->set('tableSearch', 'loc')->instance();
        $this->assertInstanceOf(ListInventoryLocations::class, $page);

        $this->assertFalse($page->getTable()->isReorderable());
    }

    /**
     * An item uses it, even a retired one: deleting is offered neither in the list nor on the
     * edit page, and the service refuses it all the same
     */
    public function test_a_location_in_use_offers_no_deletion(): void
    {
        $location = $this->location('Armario');
        $unused = $this->location('Almacén', sort: 2);
        $this->anItem(['location_id' => $location->id, 'quantity' => 0]);

        $list = Livewire::test(ListInventoryLocations::class);
        $page = $list->instance();
        $this->assertInstanceOf(ListInventoryLocations::class, $page);
        $delete = $page->getTable()->getAction('delete');
        $this->assertInstanceOf(DeleteAction::class, $delete);
        $this->assertTrue($delete->record($location)->isHidden());
        $this->assertFalse($delete->record($unused)->isHidden());

        Livewire::test(EditInventoryLocation::class, ['record' => $location->getKey()])
            ->assertActionHidden(DeleteAction::class);
        Livewire::test(EditInventoryLocation::class, ['record' => $unused->getKey()])
            ->assertActionVisible(DeleteAction::class);

        $this->assertModelExists($location);
    }

    private function location(string $name, int $sort = 1, ?string $description = null): InventoryLocationModel
    {
        return InventoryLocationModel::query()->create(['name' => $name, 'description' => $description, 'sort' => $sort]);
    }
}
