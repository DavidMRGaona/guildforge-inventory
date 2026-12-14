<?php

declare(strict_types=1);

namespace Modules\Inventory\Tests\Feature\Filament;

use App\Filament\Actions\RowDetailsAction;
use Filament\Actions\ActionGroup;
use Filament\Tables\Columns\Column;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Livewire\Livewire;
use Modules\Inventory\Filament\Resources\InventoryCategoryResource;
use Modules\Inventory\Filament\Resources\InventoryCategoryResource\Pages\ListInventoryCategories;
use Modules\Inventory\Filament\Resources\InventoryLocationResource;
use Modules\Inventory\Filament\Resources\InventoryLocationResource\Pages\ListInventoryLocations;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;

/**
 * The catalogue tables fit the panel at 375, 768, 1024 and 1280 px with the sidebar open
 * (core#383): row actions in one ⋯ menu headed by «Ver detalles», the name wraps and the
 * secondary columns show only from the width where they fit.
 */
final class CatalogueTablesFitTest extends ModuleTestCase
{
    use InteractsWithModulePanel;

    protected ?string $moduleName = 'inventory';

    protected bool $autoEnableModule = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->registerOnAdminPanel([InventoryCategoryResource::class, InventoryLocationResource::class]);
        $this->actingAsPanelAdmin();
    }

    /**
     * @return array<string, array{class-string<HasTable>, array<string, string|null>}>
     */
    public static function tables(): array
    {
        return [
            'categories' => [ListInventoryCategories::class, ['name' => null, 'updated_at' => 'md']],
            'locations' => [ListInventoryLocations::class, ['name' => null, 'description' => 'sm', 'updated_at' => 'md']],
        ];
    }

    /**
     * @param  class-string<HasTable>  $page
     * @param  array<string, string|null>  $columns
     */
    #[DataProvider('tables')]
    public function test_row_actions_sit_in_a_single_menu_headed_by_the_details(string $page, array $columns): void
    {
        $actions = $this->table($page)->getRecordActions();

        $this->assertCount(1, $actions);
        $group = $actions[0];
        $this->assertInstanceOf(ActionGroup::class, $group);
        $this->assertSame([RowDetailsAction::NAME, 'edit', 'delete'], array_keys($group->getFlatActions()));
    }

    /**
     * @param  class-string<HasTable>  $page
     * @param  array<string, string|null>  $columns
     */
    #[DataProvider('tables')]
    public function test_secondary_columns_show_from_the_width_where_they_fit(string $page, array $columns): void
    {
        $table = $this->table($page);

        $this->assertSame(array_keys($columns), array_keys($table->getColumns()));

        foreach ($columns as $name => $breakpoint) {
            $column = $table->getColumn($name);
            $this->assertInstanceOf(Column::class, $column);
            $this->assertSame($breakpoint, $column->getVisibleFrom(), $name);
        }

        $name = $table->getColumn('name');
        $this->assertInstanceOf(TextColumn::class, $name);
        $this->assertTrue($name->canWrap());
    }

    /**
     * @param  class-string<HasTable>  $page
     */
    private function table(string $page): Table
    {
        $component = Livewire::test($page)->instance();
        $this->assertInstanceOf(HasTable::class, $component);

        return $component->getTable();
    }
}
