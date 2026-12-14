<?php

declare(strict_types=1);

namespace Modules\Inventory\Filament\Resources\InventoryLocationResource\Pages;

use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Modules\Inventory\Filament\Resources\InventoryLocationResource;

final class ListInventoryLocations extends ListRecords
{
    protected static string $resource = InventoryLocationResource::class;

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
