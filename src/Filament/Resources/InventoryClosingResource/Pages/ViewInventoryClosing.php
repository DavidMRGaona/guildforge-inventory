<?php

declare(strict_types=1);

namespace Modules\Inventory\Filament\Resources\InventoryClosingResource\Pages;

use App\Filament\Concerns\HasKnowledgeGuideAction;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Resources\Pages\ViewRecord;
use Modules\Inventory\Filament\Resources\InventoryClosingResource;
use Modules\Inventory\Filament\Support\ClosingActions;
use Modules\Inventory\Filament\Support\ExportActions;

/**
 * A closing, read only: its data, its approval and the copy of the items by category; printed
 * and exported from its header
 */
final class ViewInventoryClosing extends ViewRecord
{
    use HasKnowledgeGuideAction;

    protected static string $resource = InventoryClosingResource::class;

    /**
     * @return array<Action|ActionGroup>
     */
    protected function getHeaderActions(): array
    {
        return array_filter([
            ExportActions::print(),
            ExportActions::closingMenu(),
            ClosingActions::approve(),
            // Its page is gone once it is reopened: back to the list
            ClosingActions::reopen(leavesPage: true),
            $this->knowledgeGuideAction('inventory.panel.closings'),
        ]);
    }
}
