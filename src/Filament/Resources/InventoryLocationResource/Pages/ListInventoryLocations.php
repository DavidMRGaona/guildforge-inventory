<?php

declare(strict_types=1);

namespace Modules\Inventory\Filament\Resources\InventoryLocationResource\Pages;

use App\Filament\Concerns\HasKnowledgeGuideAction;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Modules\Inventory\Filament\Resources\InventoryLocationResource;

final class ListInventoryLocations extends ListRecords
{
    use HasKnowledgeGuideAction;

    protected static string $resource = InventoryLocationResource::class;

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return array_filter([CreateAction::make(), $this->knowledgeGuideAction('inventory.panel.overview')]);
    }
}
