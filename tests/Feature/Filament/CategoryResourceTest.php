<?php

declare(strict_types=1);

namespace Modules\Inventory\Tests\Feature\Filament;

use App\Filament\Support\PanelNavigationGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;
use Modules\Inventory\Application\Authorization\InventoryPermissions;
use Modules\Inventory\Domain\Repositories\CategoryRepositoryInterface;
use Modules\Inventory\Filament\Resources\InventoryCategoryResource;
use Modules\Inventory\Filament\Resources\InventoryCategoryResource\Pages\CreateInventoryCategory;
use Modules\Inventory\Filament\Resources\InventoryCategoryResource\Pages\EditInventoryCategory;
use Modules\Inventory\Filament\Resources\InventoryCategoryResource\Pages\ListInventoryCategories;
use Modules\Inventory\Infrastructure\Persistence\Eloquent\Models\InventoryCategoryModel;
use Modules\Inventory\Tests\Support\ActsWithInventoryPermissions;
use Modules\Inventory\Tests\Support\CreatesInventoryItems;
use Modules\Inventory\Tests\Support\RacingNamesCategoryRepository;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;

/**
 * «Catálogos → Categorías de inventario»: the categories items are filed under, listed with
 * `inventory.view_any` and written with `inventory.manage`.
 */
final class CategoryResourceTest extends ModuleTestCase
{
    use ActsWithInventoryPermissions;
    use CreatesInventoryItems;
    use InteractsWithModulePanel;

    protected ?string $moduleName = 'inventory';

    protected bool $autoEnableModule = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->registerOnAdminPanel([InventoryCategoryResource::class]);
        // Writes with an account holding only `inventory.manage`, never the administrator
        $this->actingAs($this->userWith(InventoryPermissions::MANAGE));
    }

    public function test_it_sits_in_the_catalogues_group_in_its_own_slot(): void
    {
        $this->assertSame(PanelNavigationGroup::Catalogues->getLabel(), InventoryCategoryResource::getNavigationGroup());
        $this->assertSame(50, InventoryCategoryResource::getNavigationSort());
        $this->assertSame('Categorías de inventario', InventoryCategoryResource::getNavigationLabel());
        $this->assertSame('categoría de inventario', InventoryCategoryResource::getModelLabel());
        $this->assertSame('categorías de inventario', InventoryCategoryResource::getPluralModelLabel());
        $this->assertSame('categorias-de-inventario', InventoryCategoryResource::getSlug());
    }

    public function test_without_permissions_the_categories_stay_out_of_reach(): void
    {
        $category = $this->category('Mobiliario');
        $this->actingAs($this->userWith());

        $this->assertFalse(InventoryCategoryResource::canViewAny());
        $this->assertFalse(InventoryCategoryResource::canCreate());
        $this->assertFalse(InventoryCategoryResource::canEdit($category));
        $this->assertFalse(InventoryCategoryResource::canDelete($category));
        Livewire::test(ListInventoryCategories::class)->assertForbidden();
    }

    public function test_seeing_the_inventory_lists_the_categories_without_changing_them(): void
    {
        $category = $this->category('Mobiliario');
        $this->actingAs($this->userWith(InventoryPermissions::VIEW_ANY));

        $this->assertTrue(InventoryCategoryResource::canViewAny());
        $this->assertTrue(InventoryCategoryResource::canView($category));
        $this->assertFalse(InventoryCategoryResource::canCreate());
        $this->assertFalse(InventoryCategoryResource::canEdit($category));
        $this->assertFalse(InventoryCategoryResource::canDelete($category));
        $this->assertFalse(InventoryCategoryResource::canReorder());

        Livewire::test(ListInventoryCategories::class)
            ->assertOk()
            ->assertCanSeeTableRecords([$category]);
        Livewire::test(CreateInventoryCategory::class)->assertForbidden();
        Livewire::test(EditInventoryCategory::class, ['record' => $category->getKey()])->assertForbidden();
    }

    public function test_managing_the_inventory_writes_the_categories(): void
    {
        $category = $this->category('Mobiliario');
        $this->actingAs($this->userWith(InventoryPermissions::MANAGE));

        $this->assertTrue(InventoryCategoryResource::canViewAny());
        $this->assertTrue(InventoryCategoryResource::canCreate());
        $this->assertTrue(InventoryCategoryResource::canEdit($category));
        $this->assertTrue(InventoryCategoryResource::canDelete($category));
        $this->assertTrue(InventoryCategoryResource::canReorder());
        $this->assertFalse(InventoryCategoryResource::canDeleteAny());
    }

    public function test_closing_the_inventory_alone_gives_no_access_to_the_categories(): void
    {
        $this->actingAs($this->userWith(InventoryPermissions::CLOSE));

        $this->assertFalse(InventoryCategoryResource::canViewAny());
        $this->assertFalse(InventoryCategoryResource::canCreate());
    }

    public function test_a_new_category_is_saved_trimmed_and_goes_last(): void
    {
        $this->category('Mobiliario', sort: 4);

        Livewire::test(CreateInventoryCategory::class)
            ->fillForm(['name' => '  Material de juego  '])
            ->call('create')
            ->assertHasNoFormErrors();

        $category = InventoryCategoryModel::query()->where('name', 'Material de juego')->sole();
        $this->assertSame(5, $category->sort);
    }

    public function test_a_name_already_taken_is_refused_whatever_its_capitals_and_spaces(): void
    {
        $this->category('Mobiliario');

        Livewire::test(CreateInventoryCategory::class)
            ->fillForm(['name' => '  MOBILIARIO '])
            ->call('create')
            ->assertHasFormErrors(['name']);

        $this->assertSame(1, InventoryCategoryModel::query()->count());
    }

    public function test_a_name_is_required_and_at_most_eighty_characters(): void
    {
        Livewire::test(CreateInventoryCategory::class)
            ->fillForm(['name' => '   '])
            ->call('create')
            ->assertHasFormErrors(['name' => 'required']);

        Livewire::test(CreateInventoryCategory::class)
            ->fillForm(['name' => str_repeat('a', 81)])
            ->call('create')
            ->assertHasFormErrors(['name' => 'max']);

        $this->assertSame(0, InventoryCategoryModel::query()->count());
    }

    public function test_a_category_is_renamed_and_may_keep_its_own_name_in_other_capitals(): void
    {
        $category = $this->category('Mobiliario');
        $this->category('Libros y manuales');

        Livewire::test(EditInventoryCategory::class, ['record' => $category->getKey()])
            ->fillForm(['name' => 'MOBILIARIO '])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('MOBILIARIO', $category->refresh()->name);

        Livewire::test(EditInventoryCategory::class, ['record' => $category->getKey()])
            ->fillForm(['name' => 'libros y manuales'])
            ->call('save')
            ->assertHasFormErrors(['name']);

        $this->assertSame('MOBILIARIO', $category->refresh()->name);
    }

    public function test_deleting_needs_the_confirmation_box(): void
    {
        $category = $this->category('Mobiliario');

        Livewire::test(ListInventoryCategories::class)
            ->callAction(TestAction::make(DeleteAction::class)->table($category), data: ['confirmation' => false])
            ->assertHasFormErrors(['confirmation' => 'accepted']);

        $this->assertModelExists($category);

        Livewire::test(ListInventoryCategories::class)
            ->callAction(TestAction::make(DeleteAction::class)->table($category), data: ['confirmation' => true])
            ->assertHasNoFormErrors();

        $this->assertModelMissing($category);
    }

    public function test_deleting_from_the_edit_page_needs_the_confirmation_box_too(): void
    {
        $category = $this->category('Mobiliario');

        Livewire::test(EditInventoryCategory::class, ['record' => $category->getKey()])
            ->callAction(DeleteAction::class, data: ['confirmation' => false])
            ->assertHasFormErrors(['confirmation' => 'accepted']);

        $this->assertModelExists($category);

        Livewire::test(EditInventoryCategory::class, ['record' => $category->getKey()])
            ->callAction(DeleteAction::class, data: ['confirmation' => true]);

        $this->assertModelMissing($category);
    }

    public function test_the_list_follows_the_chosen_order_and_is_reordered_by_dragging(): void
    {
        $second = $this->category('Mobiliario', sort: 2);
        $first = $this->category('Material de juego', sort: 1);

        $list = Livewire::test(ListInventoryCategories::class)
            ->assertCanSeeTableRecords([$first, $second], inOrder: true);
        $page = $list->instance();
        $this->assertInstanceOf(ListInventoryCategories::class, $page);
        $this->assertTrue($page->getTable()->isReorderable());
        $this->assertSame('sort', $page->getTable()->getReorderColumn());

        $list->call('toggleTableReordering')->call('reorderTable', [$second->getKey(), $first->getKey()]);

        $this->assertSame(1, $second->refresh()->sort);
        $this->assertSame(2, $first->refresh()->sort);
    }

    public function test_a_searched_list_cannot_be_reordered(): void
    {
        $this->category('Mobiliario');

        $page = Livewire::test(ListInventoryCategories::class)->set('tableSearch', 'mobil')->instance();
        $this->assertInstanceOf(ListInventoryCategories::class, $page);

        $this->assertFalse($page->getTable()->isReorderable());
    }

    public function test_a_name_of_unicode_spaces_only_is_refused_when_creating_and_editing(): void
    {
        $existing = $this->category('Mobiliario');

        Livewire::test(CreateInventoryCategory::class)
            ->fillForm(['name' => "\u{00A0}\u{2003}"])
            ->call('create')
            ->assertHasFormErrors(['name']);

        Livewire::test(EditInventoryCategory::class, ['record' => $existing->getKey()])
            ->fillForm(['name' => "\u{00A0}"])
            ->call('save')
            ->assertHasFormErrors(['name']);

        $this->assertSame(1, InventoryCategoryModel::query()->count());
        $this->assertSame('Mobiliario', $existing->refresh()->name);
    }

    /**
     * The service found the name free, but someone saved it meanwhile: the database refuses the
     * second, and the form says the name is taken. Two names that differ only in capitals saved
     * at the very same moment both get in: an accepted limit of the check
     */
    public function test_a_name_saved_meanwhile_by_someone_else_is_reported_on_the_field(): void
    {
        $this->app->bind(CategoryRepositoryInterface::class, RacingNamesCategoryRepository::class);
        $taken = $this->category('Mobiliario');
        $other = $this->category('Libros y manuales', sort: 2);

        Livewire::test(CreateInventoryCategory::class)
            ->fillForm(['name' => 'Mobiliario'])
            ->call('create')
            ->assertHasFormErrors(['name']);

        Livewire::test(EditInventoryCategory::class, ['record' => $other->getKey()])
            ->fillForm(['name' => 'Mobiliario'])
            ->call('save')
            ->assertHasFormErrors(['name']);

        $this->assertSame(2, InventoryCategoryModel::query()->count());
        $this->assertSame('Mobiliario', $taken->refresh()->name);
        $this->assertSame('Libros y manuales', $other->refresh()->name);
    }

    public function test_someone_who_only_sees_the_categories_cannot_reorder_or_delete_them(): void
    {
        $first = $this->category('Mobiliario', sort: 1);
        $second = $this->category('Libros y manuales', sort: 2);
        $this->actingAs($this->userWith(InventoryPermissions::VIEW_ANY));

        $list = Livewire::test(ListInventoryCategories::class);
        $page = $list->instance();
        $this->assertInstanceOf(ListInventoryCategories::class, $page);
        $this->assertFalse($page->getTable()->isReorderable());

        try {
            $list->call('reorderTable', [$second->getKey(), $first->getKey()]);
        } catch (\Throwable) {
            // Refused either way
        }

        try {
            Livewire::test(ListInventoryCategories::class)
                ->callAction(TestAction::make(DeleteAction::class)->table($first), data: ['confirmation' => true]);
        } catch (\Throwable) {
            // Refused either way
        }

        $this->assertSame(1, $first->refresh()->sort);
        $this->assertSame(2, $second->refresh()->sort);
        $this->assertModelExists($first);
    }

    /**
     * An item uses it, even a retired one: deleting is offered neither in the list nor on the
     * edit page, and the service refuses it all the same
     */
    public function test_a_category_in_use_offers_no_deletion(): void
    {
        $category = $this->category('Mobiliario');
        $unused = $this->category('Libros y manuales', sort: 2);
        $this->anItem(['category_id' => $category->id, 'quantity' => 0]);

        $list = Livewire::test(ListInventoryCategories::class);
        $page = $list->instance();
        $this->assertInstanceOf(ListInventoryCategories::class, $page);
        $delete = $page->getTable()->getAction('delete');
        $this->assertInstanceOf(DeleteAction::class, $delete);
        $this->assertTrue($delete->record($category)->isHidden());
        $this->assertFalse($delete->record($unused)->isHidden());

        Livewire::test(EditInventoryCategory::class, ['record' => $category->getKey()])
            ->assertActionHidden(DeleteAction::class);
        Livewire::test(EditInventoryCategory::class, ['record' => $unused->getKey()])
            ->assertActionVisible(DeleteAction::class);

        $this->assertModelExists($category);
    }

    private function category(string $name, int $sort = 1): InventoryCategoryModel
    {
        return InventoryCategoryModel::query()->create(['name' => $name, 'sort' => $sort]);
    }
}
