<?php

declare(strict_types=1);

namespace Modules\Inventory\Filament\Resources\InventoryClosingResource\Pages;

use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;
use Modules\Inventory\Filament\Resources\InventoryClosingResource;
use Modules\Inventory\Filament\Support\ClosingActions;

/**
 * A closing, read only: its data, its approval and the copy of the items by category
 */
final class ViewInventoryClosing extends ViewRecord
{
    protected static string $resource = InventoryClosingResource::class;

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            ClosingActions::approve(),
            // Its page is gone once it is reopened: back to the list
            ClosingActions::reopen(leavesPage: true),
        ];
    }
}
