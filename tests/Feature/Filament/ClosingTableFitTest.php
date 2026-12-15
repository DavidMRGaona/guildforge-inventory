<?php

declare(strict_types=1);

namespace Modules\Inventory\Tests\Feature\Filament;

use App\Filament\Actions\RowDetailsAction;
use Filament\Actions\ActionGroup;
use Filament\Support\Enums\Alignment;
use Filament\Tables\Columns\Column;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Livewire\Livewire;
use Modules\Inventory\Filament\Resources\InventoryClosingResource;
use Modules\Inventory\Filament\Resources\InventoryClosingResource\Pages\ListInventoryClosings;
use Modules\Inventory\Filament\Support\ClosingActions;
use Modules\Inventory\Filament\Support\ExportActions;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;

/**
 * The closings table fits the panel at 375, 768, 1024 and 1280 px with the sidebar open
 * (core#383): row actions in one ⋯ menu headed by «Ver detalles», the label wraps and the
 * secondary columns show only from the width where they fit.
 */
final class ClosingTableFitTest extends ModuleTestCase
{
    use InteractsWithModulePanel;

    protected ?string $moduleName = 'inventory';

    protected bool $autoEnableModule = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->registerOnAdminPanel([InventoryClosingResource::class]);
        $this->actingAsPanelAdmin();
    }

    public function test_row_actions_sit_in_a_single_menu_headed_by_the_details(): void
    {
        $actions = $this->table()->getRecordActions();

        $this->assertCount(1, $actions);
        $group = $actions[0];
        $this->assertInstanceOf(ActionGroup::class, $group);
        $this->assertSame(
            [RowDetailsAction::NAME, 'view', ExportActions::PRINT, ExportActions::XLSX, ExportActions::CSV, ClosingActions::REOPEN, ClosingActions::APPROVE],
            array_keys($group->getFlatActions()),
        );
    }

    public function test_secondary_columns_show_from_the_width_where_they_fit(): void
    {
        $columns = [
            'label' => null,
            'closed_on' => null,
            'status' => null,
            'items_count' => 'sm',
            'total_value_cents' => 'md',
            'unvalued_count' => 'xl',
            'approved_on' => 'xl',
            'approval_reference' => '2xl',
        ];
        $table = $this->table();

        $this->assertSame(array_keys($columns), array_keys($table->getColumns()));

        foreach ($columns as $name => $breakpoint) {
            $column = $table->getColumn($name);
            $this->assertInstanceOf(Column::class, $column);
            $this->assertSame($breakpoint, $column->getVisibleFrom(), $name);
        }

        $label = $table->getColumn('label');
        $this->assertInstanceOf(TextColumn::class, $label);
        $this->assertTrue($label->canWrap());
        $this->assertSame(Alignment::Center, $table->getColumn('items_count')?->getAlignment());
        $this->assertSame(Alignment::Center, $table->getColumn('unvalued_count')?->getAlignment());
    }

    private function table(): Table
    {
        $component = Livewire::test(ListInventoryClosings::class)->instance();
        $this->assertInstanceOf(ListInventoryClosings::class, $component);

        return $component->getTable();
    }
}
