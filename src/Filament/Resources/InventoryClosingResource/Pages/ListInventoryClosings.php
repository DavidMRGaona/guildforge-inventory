<?php

declare(strict_types=1);

namespace Modules\Inventory\Filament\Resources\InventoryClosingResource\Pages;

use App\Filament\Concerns\HasKnowledgeGuideAction;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Modules\Inventory\Filament\Resources\InventoryClosingResource;
use Modules\Inventory\Filament\Support\ClosingActions;

final class ListInventoryClosings extends ListRecords
{
    use HasKnowledgeGuideAction;

    protected static string $resource = InventoryClosingResource::class;

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return array_filter([ClosingActions::close(), $this->knowledgeGuideAction('inventory.panel.closings')]);
    }
}
